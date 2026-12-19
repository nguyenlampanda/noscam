export default function ChatMessageBody({ body }) {
  if (typeof body !== 'string' || !body) return null

  const parts = body.split(/(https?:\/\/[^\s<>"']+)/gi)

  return (
    <div className="whitespace-pre-wrap break-words">
      {parts.map((part, index) => {
        if (!/^https?:\/\//i.test(part)) return part

        const url = part.replace(/[.,!?;:)\]]+$/, '')
        const suffix = part.slice(url.length)

        try {
          const parsed = new URL(url)

          if (
            !['http:', 'https:'].includes(parsed.protocol) ||
            !parsed.hostname ||
            parsed.username ||
            parsed.password
          ) return part

          return (
            <span key={index}>
              <a
                href={parsed.href}
                target="_blank"
                rel="noopener noreferrer"
                className="break-all font-medium underline underline-offset-2"
              >
                {url}
              </a>
              {suffix}
            </span>
          )
        } catch {
          return part
        }
      })}
    </div>
  )
}
