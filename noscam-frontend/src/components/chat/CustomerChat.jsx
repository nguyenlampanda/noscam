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
  const [open, setOpen] = useState(false)
  const [unread, setUnread] = useState(0)
  const [messages, setMessages] = useState([])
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
    if (!loggedIn) {
      setUnread(0)
      return
    }

    let active = true

    async function refreshUnread() {
      try {
        const response = await chatService.customer.unreadCount()
        if (!active) return

        const data = response?.data ?? response
        const count = Number(data?.unread_count ?? 0)

        setUnread(Number.isFinite(count) ? Math.max(0, count) : 0)
      } catch {
        // Giữ giao diện ổn định khi API gặp lỗi.
      }
    }

    if (!open) {
      const pollUnread = () => {
        if (document.visibilityState === 'visible') {
          refreshUnread()
        }
      }

      pollUnread()
      const timer = window.setInterval(pollUnread, 30000)
      document.addEventListener('visibilitychange', pollUnread)

      return () => {
        active = false
        window.clearInterval(timer)
        document.removeEventListener('visibilitychange', pollUnread)
      }
    }

    return () => {
      active = false
    }
  }, [loggedIn, open])

  async function loadMessages() {
    if (!sessionToken || getCustomerToken() !== sessionToken) return

    try {
      const response = await chatService.customer.messages()

      if (getCustomerToken() !== sessionToken) return

      const data = response?.data ?? response
      const items = data?.messages?.data ?? data?.messages ?? []
      setMessages(Array.isArray(items) ? items : [])
      setConversationId(data?.conversation_id ?? null)
      setError('')
    } catch (err) {
      setError('Không tải được tin nhắn.')
    }
  }

  useEffect(() => {
    if (!open || !loggedIn) return

    let active = true

    customerService.me()
      .then((response) => {
        if (active) {
          setCurrentUserId(response?.data?.user?.id ?? null)
        }
      })
      .catch(() => {
        if (active) setCurrentUserId(null)
      })

    return () => { active = false }
  }, [open, loggedIn])

  useEffect(() => {
    if (!open || !loggedIn) return

    let active = true

    async function initialize() {
      setLoading(true)
      try {
        const response = await chatService.customer.messages()
        if (!active || getCustomerToken() !== sessionToken) return
        const data = response?.data ?? response
        const items = data?.messages?.data ?? data?.messages ?? []
        setMessages(Array.isArray(items) ? items : [])
        setConversationId(data?.conversation_id ?? null)

        try {
          await chatService.customer.markRead()
          if (active && getCustomerToken() === sessionToken) {
            setUnread(0)
          }
        } catch {
          // Giữ badge nếu đánh dấu đã đọc thất bại.
        }
      } catch (err) {
        if (active) {
          setError('Không tải được tin nhắn.')
        }
      } finally {
        if (active) setLoading(false)
      }
    }

    initialize()
    return () => { active = false }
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
            if (!isActive()) return

            setMessages((previous) => {
              if (previous.some((item) => item.id === incoming.id)) {
                return previous
              }

              return [...previous, incoming]
            })

            if (
              currentUserId !== null &&
              Number(incoming.sender_id) !== Number(currentUserId)
            ) {
              chatService.customer.markRead()
                .then(() => {
                  if (isActive()) setUnread(0)
                })
                .catch(() => {})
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
  }, [open, loggedIn, conversationId, currentUserId, sessionToken])

  useEffect(() => {
    if (open) bottomRef.current?.scrollIntoView({ behavior: 'smooth' })
  }, [messages, open])

  async function sendMessage(event) {
    event.preventDefault()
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
              <div className="noscam-chat-messages flex-1 space-y-3 overflow-y-auto bg-slate-50 p-4">
                {loading && (
                  <p className="text-center text-sm text-slate-500">
                    Đang tải tin nhắn...
                  </p>
                )}
                {!loading && messages.length === 0 && (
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

              <form onSubmit={sendMessage} className="noscam-chat-form flex gap-2">
                <ChatImagePicker
                    image={image}
                    onChange={setImage}
                    onError={setError}
                    disabled={sending}
                  />
                  <input
                  disabled={sending}
                  value={body}
                  onChange={(event) => setBody(event.target.value)}
                  maxLength={5000}
                  placeholder="Nhập tin nhắn..."
                  aria-label="Nội dung tin nhắn"
                  className="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-blue-500"
                />
                <button
                  type="submit"
                  disabled={sending || (!body.trim() && !image && !attachedOrder)}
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
