import { FeatureUnavailable, useFeatureAvailability } from '../PublicWebsiteFeatures'
import ChatMessageBody from './ChatMessageBody'
import ChatOrderCard from './ChatOrderCard'
import useCustomerSession from '../customer-homepage/useCustomerSession'
import { ChatDayDivider, ChatTimestamp } from './ChatTimestamp'
import { startsNewChatDay } from '../../utils/vietnamDateTime'
import ChatImageLightbox, { ChatImagePicker } from './ChatImageLightbox'
import './CustomerChat.css'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import chatService from '../../services/chatService'
import { createChatEcho, subscribeToConversation, disconnectChatEcho } from '../../services/chatRealtime'
import customerService, { getCustomerToken } from '../../services/customerService'

async function readChatResource(
  read,
  controller = new AbortController(),
  timeoutMs = 10000
) {
  let timer
  let onAbort
  const signal = controller.signal

  try {
    if (signal.aborted) {
      throw new Error('Yêu cầu đã được hủy.')
    }

    return await Promise.race([
      Promise.resolve().then(() => {
        if (signal.aborted) {
          throw new Error('Yêu cầu đã được hủy.')
        }

        return read(signal)
      }),
      new Promise((_, reject) => {
        onAbort = () => {
          reject(new Error('Yêu cầu đã được hủy.'))
        }

        signal.addEventListener('abort', onAbort, {
          once: true,
        })

        timer = setTimeout(() => {
          reject(new Error('Quá thời gian tải tin nhắn.'))
          controller.abort()
        }, timeoutMs)
      }),
    ])
  } finally {
    clearTimeout(timer)

    if (onAbort) {
      signal.removeEventListener('abort', onAbort)
    }
  }
}

function parseChatMessages(response) {
  const data = response?.data ?? response
  const items = data?.messages?.data ?? data?.messages

  if (
    !Array.isArray(items) ||
    items.some(item => item?.id == null)
  ) {
    throw new Error('Dữ liệu tin nhắn không hợp lệ.')
  }

  return {
    items: [...new Map(
      items.map(item => [String(item.id), item])
    ).values()],
    conversationId: data?.conversation_id ?? null,
  }
}

function mergeChatSnapshot(
  snapshot,
  current,
  revisionAtStart,
  revisions
) {
  const merged = new Map(
    snapshot.map(item => [String(item.id), item])
  )

  for (const item of current) {
    const id = String(item.id)

    if ((revisions.get(id) ?? 0) > revisionAtStart) {
      merged.set(id, item)
    }
  }

  return [...merged.values()].sort((a, b) => {
    const left = Number(a.id)
    const right = Number(b.id)

    if (
      Number.isSafeInteger(left) &&
      Number.isSafeInteger(right)
    ) {
      return left - right
    }

    return String(a.created_at ?? '').localeCompare(
      String(b.created_at ?? '')
    )
  })
}

function isNearChatBottom(element, threshold = 80) {
  if (!element) return true

  return Math.max(
    0,
    element.scrollHeight -
      element.clientHeight -
      element.scrollTop
  ) <= threshold
}

function sameChatSnapshot(previous, next) {
  if (previous.length !== next.length) return false

  return previous.every((item, index) =>
    JSON.stringify(item) === JSON.stringify(next[index])
  )
}

export default function CustomerChat() {
  const token = useCustomerSession()

  return (
    <CustomerChatSession
      key={token || 'guest'}
      sessionToken={token}
    />
  )
}

function CustomerChatSession({ sessionToken }) {
  const chatAvailability = useFeatureAvailability('customer_chat')
  const [open, setOpen] = useState(false)
  const [unread, setUnread] = useState(0)
  const [messages, setMessages] = useState([])
  const [messagesLoaded, setMessagesLoaded] = useState(false)
  const [conversationId, setConversationId] = useState(null)
  const [currentUserId, setCurrentUserId] = useState(null)
  const [body, setBody] = useState('')
  const [attachedOrder, setAttachedOrder] = useState(null)
  const sendingRef = useRef(false)
  const [image, setImage] = useState(null)
  const [loading, setLoading] = useState(false)
  const [sending, setSending] = useState(false)
  const [error, setError] = useState('')
  const bottomRef = useRef(null)
  const messageListRef = useRef(null)
  const stickToBottomRef = useRef(true)
  const currentUserIdRef = useRef(null)
  const historyRefreshRef = useRef(null)
  const markHistoryReadRef = useRef(null)
  const readReceiptFlightRef = useRef(null)
  const historyRevisionRef = useRef(0)
  const messageRevisionsRef = useRef(new Map())
  const [historyError, setHistoryError] = useState('')
  const [historyRefreshing, setHistoryRefreshing] = useState(false)

  const loggedIn = Boolean(sessionToken)

  useEffect(() => {
    const openSupport = (event) => {
      if (!sessionToken || getCustomerToken() !== sessionToken) {
        return
      }

      setOpen(true)

      if (sendingRef.current) return

      const order = event.detail?.order
      const id = Number(order?.id)

      if (Number.isSafeInteger(id) && id > 0) {
        setAttachedOrder({
          id,
          code: String(order.code || ''),
          service_name: String(order.service_name || ''),
          platform: String(order.platform || ''),
          quantity: order.quantity,
          sell_amount: order.sell_amount,
          status: String(order.status || ''),
        })

        return
      }

      const code = String(event.detail?.orderCode || '')

      if (/^NS-[A-Za-z0-9-]{1,40}$/.test(code)) {
        setBody(previous => {
          const prefix = `Xin hỗ trợ đơn hàng ${code}.`

          if (previous.includes(prefix)) return previous

          return previous.trim()
            ? `${prefix}\n${previous}`
            : `${prefix} `
        })
      }
    }

    window.addEventListener(
      'noscam-open-customer-chat',
      openSupport,
    )

    return () => window.removeEventListener(
      'noscam-open-customer-chat',
      openSupport,
    )
  }, [sessionToken])


  useEffect(() => {
    if (!loggedIn || open) return

    let active = true
    let running = false
    let controller = null

    const isCurrent = () =>
      active && getCustomerToken() === sessionToken

    async function refreshUnread() {
      if (
        !isCurrent() ||
        running ||
        document.visibilityState !== 'visible'
      ) return

      running = true
      controller = new AbortController()

      try {
        const response = await readChatResource(
          signal => chatService.customer.unreadCount(signal),
          controller
        )

        if (!isCurrent()) return

        const data = response?.data ?? response
        const raw = data?.unread_count

        if (
          raw == null ||
          !['number', 'string'].includes(typeof raw) ||
          String(raw).trim() === ''
        ) return

        const count = Number(raw)

        if (Number.isSafeInteger(count) && count >= 0) {
          setUnread(count)
        }
      } catch {
        // Preserve the last confirmed unread count.
      } finally {
        running = false
        controller = null
      }
    }

    refreshUnread()

    const timer = window.setInterval(refreshUnread, 30000)

    document.addEventListener(
      'visibilitychange',
      refreshUnread
    )

    return () => {
      active = false
      controller?.abort()
      window.clearInterval(timer)
      document.removeEventListener(
        'visibilitychange',
        refreshUnread
      )
    }
  }, [loggedIn, open, sessionToken])

  async function loadMessages() {
    if (
      !sessionToken ||
      getCustomerToken() !== sessionToken
    ) return

    return historyRefreshRef.current?.(true)
  }

  useEffect(() => {
    if (!open || !loggedIn) return

    let active = true

    const controller = new AbortController()

    const isCurrent = () =>
      active && getCustomerToken() === sessionToken

    readChatResource(
      signal => customerService.me(signal),
      controller
    )
      .then(response => {
        if (!isCurrent()) return

        const id = response?.data?.user?.id ?? null

        currentUserIdRef.current = id
        setCurrentUserId(id)
      })
      .catch(() => {
        // Preserve the last confirmed account identity.
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [open, loggedIn, sessionToken])

  useEffect(() => {
    if (!open || !loggedIn) return

    let active = true
    let controller = null
    let inFlight = null
    let queued = false
    let initialized = false
    let lastReadMessageId = null
    let pendingReadMessageId = null
    let readController = null
    let lastSuccess = 0

    const isCurrent = () =>
      active && getCustomerToken() === sessionToken

    async function markHistoryRead(items) {
      if (
        !isCurrent() ||
        document.visibilityState !== 'visible' ||
        items.length === 0
      ) return

      const lastId = String(items[items.length - 1].id)

      if (lastReadMessageId === lastId) return

      if (readReceiptFlightRef.current) {
        pendingReadMessageId = lastId
        return
      }

      const flight = {}
      readReceiptFlightRef.current = flight
      readController = new AbortController()

      try {
        await readChatResource(
          signal => chatService.customer.markRead(signal),
          readController
        )

        if (isCurrent()) {
          lastReadMessageId = lastId
          setUnread(0)
        }
      } catch {
        // Preserve the last confirmed unread count.
      } finally {
        if (readReceiptFlightRef.current === flight) {
          readReceiptFlightRef.current = null
        }

        readController = null

        const pending = pendingReadMessageId
        pendingReadMessageId = null

        if (
          isCurrent() &&
          pending !== null &&
          pending !== lastId &&
          document.visibilityState === 'visible'
        ) {
          void markHistoryRead([{ id: pending }])
        }
      }
    }

    markHistoryReadRef.current = markHistoryRead

    function refresh(force = false) {
      if (!isCurrent()) return Promise.resolve()

      if (
        !force &&
        document.visibilityState !== 'visible'
      ) return Promise.resolve()

      if (inFlight) {
        if (force) queued = true
        return inFlight
      }

      if (
        !force &&
        Date.now() - lastSuccess < 25000
      ) return Promise.resolve()

      controller = new AbortController()

      const revision = historyRevisionRef.current

      setHistoryRefreshing(true)

      if (!initialized) setLoading(true)

      inFlight = (async () => {
        try {
          const response = await readChatResource(
            signal => chatService.customer.messages(signal),
            controller
          )

          if (!isCurrent()) return

          const data = parseChatMessages(response)

          const revisions = new Map(
            messageRevisionsRef.current
          )

          setMessages(previous => {
            const next = mergeChatSnapshot(
              data.items,
              previous,
              revision,
              revisions
            )

            return sameChatSnapshot(previous, next)
              ? previous
              : next
          })

          setConversationId(data.conversationId)
          setMessagesLoaded(true)
          setHistoryError('')

          initialized = true
          lastSuccess = Date.now()

          for (const [id, version] of
            messageRevisionsRef.current) {
            if (version <= revision) {
              messageRevisionsRef.current.delete(id)
            }
          }

          void markHistoryRead(data.items)
        } catch {
          if (isCurrent()) {
            setHistoryError(
              'Không tải được tin nhắn. Vui lòng thử lại.'
            )
          }
        } finally {
          if (isCurrent()) {
            setLoading(false)
            setHistoryRefreshing(false)
          }
        }
      })().finally(() => {
        inFlight = null
        controller = null

        if (queued && isCurrent()) {
          queued = false
          return refresh(true)
        }
      })

      return inFlight
    }

    historyRefreshRef.current = refresh

    void refresh(true)

    const timer = window.setInterval(
      () => { void refresh() },
      30000
    )

    const onVisibility = () => {
      if (document.visibilityState === 'visible') {
        void refresh()
      }
    }

    document.addEventListener(
      'visibilitychange',
      onVisibility
    )

    return () => {
      active = false
      queued = false
      controller?.abort()
      readController?.abort()
      pendingReadMessageId = null
      markHistoryReadRef.current = null
      historyRefreshRef.current = null

      window.clearInterval(timer)

      document.removeEventListener(
        'visibilitychange',
        onVisibility
      )
    }
  }, [open, loggedIn, sessionToken])


  useEffect(() => {
    if (!open || !loggedIn || !conversationId) return

    const token = getCustomerToken()
    if (!token) return

    if (token !== sessionToken) return

    let active = true
    let echo = null
    let unsubscribe = () => {}

    const isActive = () =>
      active && getCustomerToken() === sessionToken

    async function connect() {
      try {
        echo = await createChatEcho(token, isActive)

        if (!echo || !isActive()) {
          disconnectChatEcho(echo)
          echo = null
          return
        }

        unsubscribe = subscribeToConversation(
          echo,
          conversationId,
          (incoming) => {
            if (!isActive() || incoming?.id == null) return

            const id = String(incoming.id)

            historyRevisionRef.current += 1

            messageRevisionsRef.current.set(
              id,
              historyRevisionRef.current
            )

            setMessages(previous => {
              if (previous.some(item =>
                String(item.id) === id
              )) {
                return previous
              }

              return mergeChatSnapshot(
                [...previous, incoming],
                [],
                0,
                new Map()
              )
            })

            if (
              document.visibilityState === 'visible' &&
              currentUserIdRef.current !== null &&
              Number(incoming.sender_id) !== Number(currentUserIdRef.current)
            ) {
              void markHistoryReadRef.current?.([incoming])
            }
          }
        )
      } catch (error) {
        disconnectChatEcho(echo)
        echo = null

        if (isActive()) {
          console.warn('Chat realtime:', error.message)
        }
      }
    }

    connect()

    return () => {
      active = false

      try {
        unsubscribe()
      } finally {
        disconnectChatEcho(echo)
        echo = null
      }
    }
  }, [open, loggedIn, conversationId, sessionToken])

  useEffect(() => {
    if (open) stickToBottomRef.current = true
  }, [open])

  useEffect(() => {
    if (!open || !stickToBottomRef.current) return

    const list = messageListRef.current

    if (list) {
      list.scrollTop = list.scrollHeight
    }
  }, [messages, open])

  useEffect(() => {
    if (!open) return

    const list = messageListRef.current

    if (!list) return

    const onContentResize = () => {
      if (stickToBottomRef.current) {
        list.scrollTop = list.scrollHeight
      }
    }

    list.addEventListener('load', onContentResize, true)

    const observer = typeof ResizeObserver === 'function'
      ? new ResizeObserver(onContentResize)
      : null

    observer?.observe(list)

    return () => {
      list.removeEventListener('load', onContentResize, true)
      observer?.disconnect()
    }
  }, [open, loggedIn])

  async function sendMessage(event) {
    event.preventDefault()
    if (chatAvailability.blocked) {
      setError(chatAvailability.message)
      return
    }
    const text = body.trim()
    if (
      !sessionToken ||
      getCustomerToken() !== sessionToken ||
      sendingRef.current ||
      (!text && !image && !attachedOrder)
    ) return

    sendingRef.current = true

    setSending(true)
    setError('')

    try {
      await chatService.customer.send(
        text,
        image,
        attachedOrder?.id ?? null,
      )

      if (getCustomerToken() !== sessionToken) return

      setAttachedOrder(null)
      setBody('')
      setImage(null)
      await loadMessages()
    } catch (err) {
      if (getCustomerToken() === sessionToken) {
        setError(
          err?.data?.errors?.social_order_id?.[0]
          || 'Không gửi được tin nhắn.'
        )
      }
    } finally {
      sendingRef.current = false
      setSending(false)
    }
  }

  return (
    <div className="fixed bottom-3 right-3 z-[90] sm:bottom-5 sm:right-5">
      {open && (
        <section className="noscam-chat-panel mb-3 flex h-[min(540px,75dvh)] w-[min(370px,calc(100vw-24px))] flex-col overflow-hidden">
          <header className="noscam-chat-header flex items-center justify-between text-white">
            <div>
              <h2 className="font-bold">Hỗ trợ NoScam.vn</h2>
              <p className="text-xs text-blue-100">Nhắn tin trực tiếp với Admin</p>
            </div>
            <button
              type="button"
              onClick={() => setOpen(false)}
              aria-label="Đóng chat"
              className="rounded-lg px-3 py-1 hover:bg-blue-700"
            >
              ✕
            </button>
          </header>

          {!loggedIn ? (
            <div className="flex flex-1 flex-col items-center justify-center gap-4 px-6 text-center">
              <p className="text-sm text-slate-600">
                Đăng nhập để trò chuyện với đội ngũ hỗ trợ.
              </p>
              <Link
                to="/login"
                onClick={() => setOpen(false)}
                className="rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white"
              >
                Đăng nhập
              </Link>
            </div>
          ) : (
            <>
              <div
                ref={messageListRef}
                onScroll={event => {
                  stickToBottomRef.current =
                    isNearChatBottom(event.currentTarget)
                }}
                className="noscam-chat-messages flex-1 space-y-3 overflow-y-auto bg-slate-50 p-4"
              >
                {loading && (
                  <p role="status" className="text-center text-sm text-slate-500">
                    Đang tải tin nhắn...
                  </p>
                )}
                {!loading && !historyError && messagesLoaded && messages.length === 0 && (
                  <p className="text-center text-sm text-slate-500">
                    Xin chào! Bạn cần NoScam.vn hỗ trợ vấn đề gì?
                  </p>
                )}
                {messages.map((message, index) => {
                  const mine = Number(message.sender_id) === Number(currentUserId)
                  return (
                    <div key={message.id}>
  {startsNewChatDay(messages, index) && (
    <ChatDayDivider value={message.created_at} />
  )}
  <div
                      className={`flex ${mine ? 'justify-end' : 'justify-start'}`}
                    >
                      <div
                        className={`max-w-[85%] whitespace-pre-wrap break-words rounded-2xl px-4 py-2 text-sm ${
                          mine
                            ? 'bg-blue-600 text-white'
                            : 'border border-slate-200 bg-white text-slate-800'
                        }`}
                      >
                        {message.has_image && (
                            <ChatImageLightbox
                              messageId={message.id}
                            />
                          )}
                          {message.order_attachment && (
                            <ChatOrderCard
                              order={message.order_attachment}
                              unavailable={message.social_order_id === null}
                            />
                          )}
                          {message.body && <ChatMessageBody body={message.body} />}
                          <ChatTimestamp value={message.created_at} mine={mine} />
                      </div>
                    </div>
                    </div>
                  )
                })}
                <div ref={bottomRef} />
              </div>

              {historyError && (
                <div className="flex items-center justify-between gap-2 border-t border-slate-100 px-4 py-2">
                  <p role="alert" className="text-xs text-red-600">
                    {historyError}
                  </p>
                  <button
                    type="button"
                    disabled={historyRefreshing}
                    onClick={() => { void loadMessages() }}
                    className="shrink-0 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 disabled:opacity-50"
                  >
                    Tải lại
                  </button>
                </div>
              )}

              {error && (
                <p role="alert" className="px-4 py-2 text-xs text-red-600">
                  {error}
                </p>
              )}

              {attachedOrder && (
                <div className="max-h-52 shrink-0 overflow-y-auto px-3">
                  <ChatOrderCard
                    order={attachedOrder}
                    draft
                    disabled={sending}
                    onRemove={() => setAttachedOrder(null)}
                  />
                </div>
              )}

              <FeatureUnavailable feature="customer_chat" className="mx-3 my-2" />
              <form onSubmit={sendMessage} className="noscam-chat-form flex gap-2">
                <ChatImagePicker
                    image={image}
                    onChange={setImage}
                    onError={setError}
                    disabled={sending || chatAvailability.blocked}
                  />
                  <input
                  disabled={sending || chatAvailability.blocked}
                  value={body}
                  onChange={(event) => setBody(event.target.value)}
                  maxLength={5000}
                  placeholder="Nhập tin nhắn..."
                  aria-label="Nội dung tin nhắn"
                  className="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-blue-500"
                />
                <button
                  type="submit"
                  disabled={chatAvailability.blocked || sending || (!body.trim() && !image && !attachedOrder)}
                  className="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                >
                  Gửi
                </button>
              </form>
            </>
          )}
        </section>
      )}

      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-label={open ? 'Đóng Chat hỗ trợ' : 'Chat hỗ trợ'}
        className="ml-auto flex min-h-11 items-center gap-2 rounded-full bg-blue-600 px-3 py-2.5 text-xs font-bold text-white shadow-xl ring-2 ring-white transition hover:bg-blue-700 sm:px-5 sm:py-4 sm:text-sm"
      >
        <span aria-hidden="true">✉</span>
        {!open && loggedIn && unread > 0 && (
          <span
            aria-label={`${unread} tin nhắn chưa đọc`}
            className="absolute -right-1 -top-1 flex min-h-6 min-w-6 items-center justify-center rounded-full border-2 border-white bg-red-600 px-1 text-xs font-bold text-white"
          >
            {unread >= 10 ? '10+' : unread}
          </span>
        )}
        {open ? 'Đóng' : 'Chat'}<span className="hidden sm:inline">{open ? '' : ' hỗ trợ'}</span>
      </button>
    </div>
  )
}
