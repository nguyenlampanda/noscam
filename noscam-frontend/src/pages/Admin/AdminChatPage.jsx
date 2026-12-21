import AdminChatCustomerPicker from '../../components/chat/AdminChatCustomerPicker'
import { useLocation, useNavigate } from 'react-router-dom'
import ChatMessageBody from '../../components/chat/ChatMessageBody'
import ChatOrderCard from '../../components/chat/ChatOrderCard'
import { ChatDayDivider, ChatTimestamp } from '../../components/chat/ChatTimestamp'
import { startsNewChatDay, vietnamDateTime } from '../../utils/vietnamDateTime'
import ChatImageLightbox, { ChatImagePicker } from '../../components/chat/ChatImageLightbox'
import { useCallback, useEffect, useRef, useState } from 'react'
import AdminNav from '../../components/admin/AdminNav'
import chatService from '../../services/chatService'
import adminService from '../../services/adminService'
import { getAdminToken } from '../../services/adminService'
import { createChatEcho, subscribeToConversation, disconnectChatEcho } from '../../services/chatRealtime'

function extractItems(response, key) {
  const data = response?.data ?? response
  const value = data?.[key] ?? data
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  return []
}

export default function AdminChatPage() {
  const [conversations, setConversations] = useState([])
  const [selected, setSelected] = useState(null)
  const [messages, setMessages] = useState([])
  const [currentUserId, setCurrentUserId] = useState(null)
  const [body, setBody] = useState('')
  const [image, setImage] = useState(null)
  const [loading, setLoading] = useState(true)
  const [loadingMessages, setLoadingMessages] = useState(false)
  const [sending, setSending] = useState(false)
  const [error, setError] = useState('')
  const bottomRef = useRef(null)
  const location = useLocation()
  const navigate = useNavigate()
  const [attachedOrder, setAttachedOrder] = useState(null)
  const [starting, setStarting] = useState(false)
  const startRef = useRef(false)
  const messageRequestRef = useRef(0)

  const startConversation = useCallback(async (
    customerId, socialOrderId = null, draft = ''
  ) => {
    if (startRef.current) return
    startRef.current = true
    setStarting(true)
    setError('')

    try {
      const response = await chatService.admin.start(
        customerId, socialOrderId
      )
      const data = response?.data ?? response

      if (!data?.conversation?.id) {
        throw new Error('Invalid conversation')
      }

      messageRequestRef.current += 1
      setMessages([])
      setSelected(data.conversation)
      setAttachedOrder(data.order_attachment ?? null)
      setBody(draft)
      setImage(null)
    } catch {
      setError('Không thể mở cuộc trò chuyện với khách hàng.')
    } finally {
      startRef.current = false
      setStarting(false)
    }
  }, [])



  const loadConversations = useCallback(async () => {
    try {
      const response = await chatService.admin.conversations()
      setConversations(extractItems(response, 'conversations'))
      setError('')
    } catch (err) {
      setError('Không tải được danh sách trò chuyện.')
    } finally {
      setLoading(false)
    }
  }, [])

  const loadMessages = useCallback(async (conversationId) => {
    if (!conversationId) return

    const requestId = ++messageRequestRef.current
    setLoadingMessages(true)
    try {
      const response = await chatService.admin.messages(conversationId)
      if (requestId !== messageRequestRef.current) return
      setMessages(extractItems(response, 'messages'))
      setError('')

      try {
        await chatService.admin.markRead(conversationId)
        window.dispatchEvent(new Event('noscam-chat-unread-refresh'))
        await loadConversations()
      } catch {
        // Không đánh dấu đã đọc nếu API thất bại.
      }
    } catch (err) {
      setError('Không tải được tin nhắn.')
    } finally {
      if (requestId === messageRequestRef.current) {
        setLoadingMessages(false)
      }
    }
  }, [loadConversations])

  useEffect(() => {
    let active = true

    adminService.me()
      .then((response) => {
        if (active) {
          setCurrentUserId(
            response?.data?.user?.id ??
            response?.user?.id ??
            null
          )
        }
      })
      .catch(() => {
        if (active) setCurrentUserId(null)
      })

    return () => { active = false }
  }, [])

  useEffect(() => {
    const params = new URLSearchParams(location.search)
    const customerId = Number(params.get('customer'))
    const orderId = Number(params.get('social_order'))
    const digitalCode = params.get('digital_order') || ''

    if (!Number.isSafeInteger(customerId) || customerId <= 0) return
    if (sending || starting || startRef.current) return

    const draft = /^[A-Za-z0-9-]{1,50}$/.test(digitalCode)
      ? `Về đơn hàng ${digitalCode}: `
      : ''

    startConversation(
      customerId,
      Number.isSafeInteger(orderId) && orderId > 0 ? orderId : null,
      draft,
    )

    navigate('/admin/chat', { replace: true })
  }, [location.search, navigate, startConversation, sending, starting])

  useEffect(() => {
    loadConversations()
  }, [loadConversations])

  useEffect(() => {
    if (!selected) return
    loadMessages(selected.id)
  }, [selected, loadMessages])


  useEffect(() => {
    if (!selected?.id) return

    const token = getAdminToken()
    if (!token) return

    let active = true
    let echo = null
    let unsubscribe = () => {}

    const isActive = () =>
      active && getAdminToken() === token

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
          selected.id,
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
              chatService.admin.markRead(selected.id)
                .then(() => {
                  if (!isActive()) return
                  window.dispatchEvent(
                    new Event('noscam-chat-unread-refresh')
                  )
                  loadConversations()
                })
                .catch(() => {})
            }

            loadConversations()
          }
        )
      } catch (error) {
        disconnectChatEcho(echo)
        echo = null

        if (isActive()) {
          console.warn('Admin Chat realtime:', error.message)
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
  }, [selected?.id, currentUserId, loadConversations])

  useEffect(() => {
    const timer = setInterval(() => {
      loadConversations()
    }, 5000)

    return () => clearInterval(timer)
  }, [loadConversations])

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth' })
  }, [messages])

  async function sendMessage(event) {
    event.preventDefault()
    const text = body.trim()
    if (!selected || (!text && !image && !attachedOrder) || sending || starting) return

    setSending(true)
    setError('')

    try {
      await chatService.admin.send(
        selected.id, text, image, attachedOrder?.id ?? null
      )
      setAttachedOrder(null)
      setBody('')
      setImage(null)
      await loadMessages(selected.id)
      await loadConversations()
    } catch (err) {
      setError('Không gửi được tin nhắn.')
    } finally {
      setSending(false)
    }
  }

  return (
    <div className="min-h-screen bg-slate-50">
      <AdminNav />

      <main className="admin-compact-v16 mx-auto max-w-7xl px-4 py-8">
        <div className="mb-6">
          <h1 className="text-2xl font-black text-slate-900">
            Tin nhắn khách hàng
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Quản lý và trả lời yêu cầu hỗ trợ từ khách hàng.
          </p>
        </div>

        {error && (
          <p role="alert" className="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700">
            {error}
          </p>
        )}

        <div className="grid min-h-[620px] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:grid-cols-[320px_1fr]">
          <aside className={`${selected ? "hidden md:block" : "block"} border-b border-slate-200 md:border-b-0 md:border-r`}>
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <h2 className="font-bold">Cuộc trò chuyện</h2>
              <button
                type="button"
                onClick={loadConversations}
                className="text-sm font-semibold text-blue-600 hover:underline"
              >
                Làm mới
              </button>
            </div>

            <AdminChatCustomerPicker
              onSelect={startConversation}
              disabled={sending || starting}
            />

            <div className="max-h-[550px] overflow-y-auto">
              {loading && (
                <p className="p-5 text-sm text-slate-500">Đang tải...</p>
              )}

              {!loading && conversations.length === 0 && (
                <p className="p-5 text-sm text-slate-500">
                  Chưa có cuộc trò chuyện nào.
                </p>
              )}

              {conversations.map((conversation) => (
                <button
                  key={conversation.id}
                  type="button"
                  onClick={() => { if (sending || starting) return; messageRequestRef.current += 1; setMessages([]); setAttachedOrder(null); setImage(null); setBody(''); setSelected(conversation) }}
                  className={`block w-full border-b border-slate-100 px-5 py-4 text-left hover:bg-blue-50 ${
                    selected?.id === conversation.id ? 'bg-blue-50' : ''
                  }`}
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="truncate font-bold text-slate-800">
                      {conversation.customer?.name ||
                        `Khách hàng #${conversation.customer_id}`}
                    </span>
                    {conversation.unread_count > 0 && (
                      <span className="rounded-full bg-blue-600 px-2 py-0.5 text-xs text-white">
                        {conversation.unread_count >= 10 ? '10+' : conversation.unread_count}
                      </span>
                    )}
                  </div>
                  <p className="mt-1 text-xs text-slate-400">
                    Tin nhắn cuối: {vietnamDateTime(conversation.last_message_at)}
                  </p>
                </button>
              ))}
            </div>
          </aside>

          <section className={`${selected ? "flex" : "hidden md:flex"} min-h-[540px] flex-col`}>
            {!selected ? (
              <div className="flex flex-1 items-center justify-center p-8 text-center text-slate-500">
                Chọn một cuộc trò chuyện để xem tin nhắn.
              </div>
            ) : (
              <>
                <header className="border-b border-slate-100 px-5 py-4">
                  <button
                    type="button"
                    onClick={() => { if (sending || starting) return; messageRequestRef.current += 1; setMessages([]); setAttachedOrder(null); setImage(null); setBody(''); setSelected(null) }}
                    className="mb-3 rounded-lg bg-blue-50 px-3 py-2 text-sm font-bold text-blue-700 md:hidden"
                  >
                    ← Quay lại danh sách
                  </button>
                  <h2 className="font-bold text-slate-900">
                    {selected.customer?.name ||
                      `Khách hàng #${selected.customer_id}`}
                  </h2>
                  <p className="text-xs text-slate-500">
                    Đang trò chuyện với khách hàng
                  </p>
                </header>

                <div className="flex-1 space-y-3 overflow-y-auto bg-slate-50 p-5">
                  {loadingMessages && (
                    <p className="text-center text-sm text-slate-500">
                      Đang tải tin nhắn...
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
                          className={`max-w-[80%] whitespace-pre-wrap break-words rounded-2xl px-4 py-3 text-sm ${
                            mine
                              ? 'bg-blue-600 text-white'
                              : 'border border-slate-200 bg-white text-slate-800'
                          }`}
                        >
                          {message.has_image && (
                            <ChatImageLightbox
                              messageId={message.id} admin
                            />
                          )}
                          {message.order_attachment && (
                            <ChatOrderCard
                              order={message.order_attachment}
                              unavailable={message.social_order_id === null}
                              admin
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

                <form
                  onSubmit={sendMessage}
                  className="relative flex gap-3 border-t border-slate-200 p-4"
                >
                  {attachedOrder && (
                    <div className="absolute bottom-full left-0 w-full bg-white p-2">
                      <ChatOrderCard
                        order={attachedOrder}
                        admin
                        draft
                        disabled={sending || starting}
                        onRemove={() => setAttachedOrder(null)}
                      />
                    </div>
                  )}
                  <ChatImagePicker
                    image={image}
                    onChange={setImage}
                    onError={setError}
                    disabled={sending}
                  />
                  <input
                    value={body}
                    onChange={(event) => setBody(event.target.value)}
                    maxLength={5000}
                    placeholder="Nhập câu trả lời..."
                    aria-label="Nội dung trả lời"
                    className="min-w-0 flex-1 rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-blue-500"
                  />
                  <button
                    type="submit"
                    disabled={sending || starting || (!body.trim() && !image && !attachedOrder)}
                    className="rounded-xl bg-blue-600 px-5 py-3 font-bold text-white disabled:opacity-50"
                  >
                    Gửi
                  </button>
                </form>
              </>
            )}
          </section>
        </div>
      </main>
    </div>
  )
}
