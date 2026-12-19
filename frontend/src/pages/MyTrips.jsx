import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import api, { errorMessage } from '../api'
import { TRIP_STATUS } from '../constants'
import { dateRange } from '../format'

const smallButton = 'rounded border px-3 py-1.5 text-sm hover:bg-gray-100 disabled:opacity-60'

function TripCard({ trip, busy, onDuplicate, onArchive, onRestore, onDelete }) {
  const status = TRIP_STATUS[trip.status]

  return (
    <li className="rounded-xl bg-white p-4 shadow">
      <div className="flex items-start justify-between gap-3">
        <h2 className="text-lg font-semibold">{trip.title}</h2>
        <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium ${status.className}`}>{status.label}</span>
      </div>

      <p className="mt-1 text-sm text-gray-600">
        {dateRange(trip)}
        {trip.day_count ? ` · ${trip.day_count} days` : ''} · {trip.travelers} {trip.travelers === 1 ? 'traveler' : 'travelers'}
      </p>
      <p className="mt-2 text-sm text-gray-800">{trip.destinations.map((d) => d.name).join(' → ')}</p>

      <div className="mt-4 flex flex-wrap gap-2">
        {!trip.archived && (
          <>
            <Link className="rounded bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white" to={`/my-trips/${trip.id}/itinerary`}>
              {trip.has_itinerary ? 'Open itinerary' : 'Plan itinerary'}
            </Link>
            <Link className={smallButton} to={`/my-trips/${trip.id}/edit`}>Edit</Link>
          </>
        )}
        <button className={smallButton} disabled={busy} onClick={() => onDuplicate(trip)}>Duplicate</button>
        {trip.archived ? (
          <button className={smallButton} disabled={busy} onClick={() => onRestore(trip)}>Restore</button>
        ) : (
          <button className={smallButton} disabled={busy} onClick={() => onArchive(trip)}>Archive</button>
        )}
        <button
          className="rounded border border-red-300 px-3 py-1.5 text-sm text-red-700 hover:bg-red-50 disabled:opacity-60"
          disabled={busy}
          onClick={() => onDelete(trip)}
        >
          Delete
        </button>
      </div>
    </li>
  )
}

export default function MyTrips() {
  const navigate = useNavigate()
  const [tab, setTab] = useState('active')
  const [trips, setTrips] = useState([])
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let ignore = false

    api
      .get('/my-trips', { params: { archived: tab === 'archived' ? 1 : 0 } })
      .then((res) => {
        if (!ignore) setTrips(res.data)
      })
      .catch((err) => {
        if (!ignore) setError(errorMessage(err))
      })
      .finally(() => {
        if (!ignore) setLoading(false)
      })

    return () => {
      ignore = true
    }
  }, [tab, reload])

  function chooseTab(next) {
    setTab(next)
    setLoading(true)
    setError('')
  }

  async function act(request, after) {
    setBusy(true)
    setError('')

    try {
      const res = await request()
      if (after) after(res.data)
      else setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  const duplicate = (trip) => act(() => api.post(`/my-trips/${trip.id}/duplicate`), (copy) => navigate(`/my-trips/${copy.id}/edit`))
  const archive = (trip) => act(() => api.post(`/my-trips/${trip.id}/archive`))
  const restore = (trip) => act(() => api.delete(`/my-trips/${trip.id}/archive`))
  const remove = (trip) => {
    if (!window.confirm(`Delete "${trip.title}"? Its itinerary is deleted too and this cannot be undone.`)) return
    act(() => api.delete(`/my-trips/${trip.id}`))
  }

  return (
    <div className="mx-auto max-w-5xl p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-3xl font-bold">My trips</h1>
          <p className="mt-1 text-gray-600">Plan trips with several stops, then build a day-by-day itinerary for each.</p>
        </div>
        <Link className="rounded bg-blue-600 px-4 py-2 font-semibold text-white" to="/my-trips/new">New trip</Link>
      </div>

      {error && <p className="mt-4 rounded bg-red-50 p-2 text-red-700">{error}</p>}

      <div className="mt-6 flex gap-1 border-b text-sm">
        {[['active', 'Active'], ['archived', 'Archived']].map(([key, label]) => (
          <button
            key={key}
            className={`px-4 py-2 ${tab === key ? 'border-b-2 border-blue-700 font-semibold text-blue-700' : 'text-gray-600'}`}
            onClick={() => chooseTab(key)}
          >
            {label}
          </button>
        ))}
      </div>

      {loading ? (
        <div className="mt-4 grid gap-4 sm:grid-cols-2" aria-hidden="true">
          {[0, 1].map((i) => <div key={i} className="skeleton h-40 rounded-xl" />)}
        </div>
      ) : trips.length === 0 ? (
        <p className="mt-4 rounded-lg bg-white p-4 text-gray-700 shadow">
          {tab === 'archived' ? 'No archived trips.' : 'You have no trips yet. Create one to get started.'}
        </p>
      ) : (
        <ul className="mt-4 grid gap-4 sm:grid-cols-2">
          {trips.map((trip) => (
            <TripCard key={trip.id} trip={trip} busy={busy} onDuplicate={duplicate} onArchive={archive} onRestore={restore} onDelete={remove} />
          ))}
        </ul>
      )}
    </div>
  )
}
