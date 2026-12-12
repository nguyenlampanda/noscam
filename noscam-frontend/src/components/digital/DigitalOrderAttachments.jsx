import { useEffect, useState } from 'react'
import { API_BASE_URL } from '../../services/apiClient'

// NOSCAM_DIGITAL_PRIVATE_IMAGES_V1

function PrivateImage({ endpoint, token, index }) {
  const [url, setUrl] = useState('')
  const [error, setError] = useState(false)
  const [retry, setRetry] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    let objectUrl = ''

    setUrl('')
    setError(false)

    async function load() {
      try {
        if (!token) throw new Error('Unauthorized')

        const response = await fetch(
          `${API_BASE_URL}${endpoint}`,
          {
            headers: {
              Authorization: `Bearer ${token}`,
              Accept: 'image/jpeg,image/png,image/webp',
            },
            cache: 'no-store',
            signal: controller.signal,
          }
        )

        if (!response.ok) {
          throw new Error('Cannot load image')
        }

        const blob = await response.blob()

        if (![
          'image/jpeg',
          'image/png',
          'image/webp',
        ].includes(blob.type)) {
          throw new Error('Invalid image')
        }

        if (controller.signal.aborted) return

        objectUrl = URL.createObjectURL(blob)
        setUrl(objectUrl)
      } catch {
        if (!controller.signal.aborted) {
          setError(true)
        }
      }
    }

    load()

    return () => {
      controller.abort()
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [endpoint, token, retry])

  return (
    <div className="min-w-0">
      <div className="flex aspect-square items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
        {error ? (
          <button
            type="button"
            onClick={() => setRetry(value => value + 1)}
            className="p-2 text-center text-xs text-blue-600"
          >
            Không tải được ảnh. Thử lại
          </button>
        ) : url ? (
          <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className="block h-full w-full cursor-zoom-in"
            aria-label={`Xem ảnh ${index + 1}`}
          >
            <img
              src={url}
              alt={`Ảnh đính kèm ${index + 1}`}
              className="h-full w-full object-contain"
            />
          </a>
        ) : (
          <span className="text-xs text-slate-400">
            Đang tải...
          </span>
        )}
      </div>

      <p className="mt-1 text-center text-xs text-slate-500">
        Ảnh {index + 1}
      </p>
    </div>
  )
}

export default function DigitalOrderAttachments({
  order,
  token,
  admin = false,
}) {
  const images = order?.request_data?._attachments

  if (!Array.isArray(images) || images.length === 0) {
    return null
  }

  const prefix = admin ? '/admin/digital/orders' : '/digital/orders'

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-3">
      <div className="mb-3 flex items-center justify-between gap-2">
        <h3 className="text-sm font-bold text-slate-900">
          Ảnh khách gửi
        </h3>

        <span className="text-xs text-slate-500">
          {images.length} ảnh
        </span>
      </div>

      <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
        {images.map((_, index) => (
          <PrivateImage
            key={`${order.id}-${index}`}
            endpoint={`${prefix}/${order.id}/attachments/${index}`}
            token={token}
            index={index}
          />
        ))}
      </div>

      <p className="mt-2 text-xs text-slate-500">
        Bấm vào ảnh để xem kích thước lớn.
      </p>
    </section>
  )
}
