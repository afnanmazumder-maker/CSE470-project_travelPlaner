import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { errorMessage } from '../api'
import FloatingNotice from '../components/FloatingNotice'
import { announceUnread, received, TYPE_ICONS } from '../notificationFormat'

const tabClass = (active) =>
  `px-3 py-2 ${active ? 'border-b-2 border-blue-700 font-semibold text-blue-700' : 'text-gray-600 hover:text-blue-700'}`

// R18: the notification inbox (reminders, deadlines, digests and price drops).
export default function Notifications() {
  const [filter, setFilter] = useState('all')
  const [page, setPage] = useState(1)
  const [data, setData] = useState(null)
  const [running, setRunning] = useState(false)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let ignore = false

    api
      .get('/notifications', { params: { filter, page } })
      .then((res) => {
        if (ignore) return
        setData(res.data)
        announceUnread(res.data.unread_count)
      })
      .catch((err) => {
        if (!ignore) setError(errorMessage(err))
      })

    return () => {
      ignore = true
    }
  }, [filter, page, reload])

  function choose(next) {
    setFilter(next)
    setPage(1)
  }

  async function markRead(item) {
    try {
      const res = await api.post(`/notifications/${item.id}/read`)
      announceUnread(res.data.unread_count)
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  async function markAllRead() {
    try {
      await api.post('/notifications/read-all')
      announceUnread(0)
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  async function remove(item) {
    try {
      const res = await api.delete(`/notifications/${item.id}`)
      announceUnread(res.data.unread_count)
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  async function runNow() {
    setRunning(true)
    setError('')
    try {
      const res = await api.post('/reminders/run')
      setNotice(res.data.total ? `${res.data.total} new reminder${res.data.total === 1 ? '' : 's'}.` : 'No reminders are due right now.')
      announceUnread(res.data.unread_count)
      setPage(1)
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setRunning(false)
    }
  }

  return (
    <div className="mx-auto max-w-3xl p-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-3xl font-bold">Notifications</h1>
          <p className="text-gray-600">Reminders for check-in, flights, payments, cancellation and visa deadlines.</p>
        </div>
        <div className="flex flex-wrap gap-2 text-sm">
          <Link className="rounded border px-3 py-1.5" to="/timeline">Trip timeline</Link>
          <Link className="rounded border px-3 py-1.5" to="/notifications/settings">Settings</Link>
        </div>
      </div>

      <FloatingNotice notice={notice} error={error} setNotice={setNotice} setError={setError} />

      <div className="mt-6 flex flex-wrap items-end justify-between gap-2 border-b">
        <nav className="flex text-sm">
          <button className={tabClass(filter === 'all')} onClick={() => choose('all')}>All</button>
          <button className={tabClass(filter === 'unread')} onClick={() => choose('unread')}>
            Unread{data?.unread_count ? ` (${data.unread_count})` : ''}
          </button>
        </nav>
        <div className="flex gap-2 pb-2 text-sm">
          <button className="rounded border px-3 py-1" onClick={markAllRead} disabled={!data?.unread_count}>
            Mark all as read
          </button>
          <button className="rounded bg-blue-600 px-3 py-1 font-semibold text-white" onClick={runNow} disabled={running}>
            {running ? 'Checking...' : 'Check for reminders now'}
          </button>
        </div>
      </div>

      {data === null && !error && <p className="mt-6 text-gray-600">Loading...</p>}

      {data?.data.length === 0 && (
        <p className="mt-6 rounded-lg bg-white p-6 text-center text-gray-600 shadow">
          {filter === 'unread' ? 'You have read everything.' : 'No notifications yet. Reminders appear here as your trips get close.'}
        </p>
      )}

      <ul className="mt-4 space-y-3">
        {data?.data.map((item) => (
          <li
            key={item.id}
            className={`rounded-lg p-4 shadow ${item.is_read ? 'bg-white' : 'bg-blue-50 ring-1 ring-blue-200'}`}
          >
            <div className="flex items-start gap-3">
              <span className="text-2xl" aria-hidden="true">{TYPE_ICONS[item.type] || '🔔'}</span>
              <div className="min-w-0 flex-1">
                <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">
                  {item.type_label}
                  {item.budget ? ` · ${item.budget.title}` : ''}
                  {' · '}
                  {received(item.created_at)}
                </p>
                <p className="mt-1 font-semibold">{item.title}</p>
                <p className="mt-1 whitespace-pre-line text-gray-700">{item.message}</p>
                <div className="mt-2 flex flex-wrap gap-3 text-sm">
                  {item.url && (
                    <Link className="text-blue-600" to={item.url} onClick={() => !item.is_read && markRead(item)}>
                      Open →
                    </Link>
                  )}
                  {!item.is_read && <button className="text-gray-600" onClick={() => markRead(item)}>Mark as read</button>}
                  <button className="text-red-700" onClick={() => remove(item)}>Delete</button>
                  {item.sent_at && <span className="text-gray-400">Emailed too</span>}
                </div>
              </div>
            </div>
          </li>
        ))}
      </ul>

      {data && data.last_page > 1 && (
        <div className="mt-4 flex items-center gap-2 text-sm">
          <button className="rounded border px-3 py-1" disabled={page <= 1} onClick={() => setPage(page - 1)}>← Newer</button>
          <span className="text-gray-600">Page {data.current_page} of {data.last_page}</span>
          <button className="rounded border px-3 py-1" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Older →</button>
        </div>
      )}
    </div>
  )
}
