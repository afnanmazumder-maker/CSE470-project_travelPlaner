import { useEffect, useState } from 'react'
import { NavLink } from 'react-router-dom'
import api from '../api'

// R18: header bell with the number of unread notifications. It refreshes every
// minute, and at once when the inbox announces a change.
export default function NotificationBell({ className }) {
  const [unread, setUnread] = useState(0)

  useEffect(() => {
    let ignore = false

    function load() {
      api
        .get('/notifications/unread-count')
        .then((res) => {
          if (!ignore) setUnread(res.data.unread_count)
        })
        .catch(() => {})
    }

    function onChange(e) {
      if (typeof e.detail?.unread === 'number') setUnread(e.detail.unread)
      else load()
    }

    load()
    const timer = setInterval(load, 60000)
    window.addEventListener('notifications:changed', onChange)

    return () => {
      ignore = true
      clearInterval(timer)
      window.removeEventListener('notifications:changed', onChange)
    }
  }, [])

  return (
    <NavLink
      to="/notifications"
      className={(state) => `${className(state)} relative`}
      aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}
      title="Notifications"
    >
      🔔
      {unread > 0 && (
        <span className="absolute -right-1 -top-1 min-w-5 rounded-full bg-red-600 px-1 text-center text-xs font-bold text-white">
          {unread > 99 ? '99+' : unread}
        </span>
      )}
    </NavLink>
  )
}
