// R18: shared display helpers for notifications and the trip timeline.

export const TYPE_ICONS = {
  checkin_open: '🛫',
  flight_soon: '⏰',
  payment_due: '💳',
  cancellation_deadline: '⚠️',
  visa_deadline: '🛂',
  document_expiry: '📄',
  daily_digest: '🗓️',
  price_drop: '📉',
}

export const EVENT_STYLES = {
  flight_departure: { icon: '🛫', tone: 'border-blue-300' },
  flight_arrival: { icon: '🛬', tone: 'border-blue-300' },
  check_in: { icon: '🏨', tone: 'border-green-300' },
  check_out: { icon: '🧳', tone: 'border-green-300' },
  activity: { icon: '🎟️', tone: 'border-amber-300' },
  payment_due: { icon: '💳', tone: 'border-purple-300' },
  cancellation_deadline: { icon: '⚠️', tone: 'border-red-300' },
}

// Tells the header bell to refresh its unread count after the inbox changed.
export function announceUnread(count) {
  window.dispatchEvent(new CustomEvent('notifications:changed', { detail: { unread: count } }))
}

// created_at comes with a time zone (ISO), so it is shown in the browser's local time.
export function received(iso) {
  if (!iso) return ''
  const date = new Date(iso)
  const minutes = Math.round((Date.now() - date.getTime()) / 60000)
  if (minutes < 1) return 'just now'
  if (minutes < 60) return `${minutes} min ago`
  if (minutes < 24 * 60) return `${Math.round(minutes / 60)} h ago`
  return date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
}

// Timeline dates are local trip dates such as "2026-12-05".
export function dayHeading(date) {
  return new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
  })
}
