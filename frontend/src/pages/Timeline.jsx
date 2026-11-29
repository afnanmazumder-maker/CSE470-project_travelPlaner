import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import api, { errorMessage } from '../api'
import { dayHeading, EVENT_STYLES } from '../notificationFormat'
import { clock, label } from '../travelFormat'

const inputClass = 'mt-1 w-full rounded border px-3 py-2'

// R18: one timeline of flights, stays, activities and booking deadlines, for all
// trips or for one trip (an R7 budget, including group trips from R16).
export default function Timeline() {
  const [searchParams, setSearchParams] = useSearchParams()
  const tripId = searchParams.get('trip') || ''
  const [trips, setTrips] = useState([])
  const [includePast, setIncludePast] = useState(false)
  const [data, setData] = useState(null)
  const [error, setError] = useState('')

  useEffect(() => {
    api.get('/trips').then((res) => setTrips(res.data)).catch(() => setTrips([]))
  }, [])

  useEffect(() => {
    let ignore = false
    const url = tripId ? `/budgets/${tripId}/timeline` : '/timeline'

    api
      .get(url, { params: { include_past: includePast ? 1 : 0 } })
      .then((res) => {
        if (!ignore) {
          setData(res.data)
          setError('')
        }
      })
      .catch((err) => {
        if (!ignore) {
          setData(null)
          setError(errorMessage(err))
        }
      })

    return () => {
      ignore = true
    }
  }, [tripId, includePast])

  function chooseTrip(e) {
    const next = new URLSearchParams(searchParams)
    if (e.target.value) next.set('trip', e.target.value)
    else next.delete('trip')
    setSearchParams(next, { replace: true })
  }

  return (
    <div className="mx-auto max-w-3xl p-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-3xl font-bold">Trip timeline</h1>
          <p className="text-gray-600">Flights, stays, activities and deadlines in one list, day by day.</p>
        </div>
        <Link className="rounded border px-3 py-1.5 text-sm" to="/notifications">🔔 Notifications</Link>
      </div>

      <div className="mt-6 flex flex-wrap items-end gap-4 rounded-lg bg-white p-4 shadow">
        <label className="min-w-60 flex-1 text-sm">
          Trip
          <select className={inputClass} value={tripId} onChange={chooseTrip}>
            <option value="">All my bookings</option>
            {trips.map((t) => (
              <option key={t.id} value={t.id}>
                {t.title}{t.role !== 'owner' ? ` (${t.role})` : ''}
              </option>
            ))}
          </select>
        </label>
        <label className="flex items-center gap-2 pb-2 text-sm">
          <input type="checkbox" checked={includePast} onChange={(e) => setIncludePast(e.target.checked)} />
          Show past days
        </label>
      </div>

      {error && <p className="mt-4 rounded bg-red-50 p-2 text-red-700">{error}</p>}
      {data === null && !error && <p className="mt-6 text-gray-600">Loading...</p>}

      {data?.count === 0 && (
        <p className="mt-6 rounded-lg bg-white p-6 text-center text-gray-600 shadow">
          Nothing planned yet. <Link className="text-blue-600" to="/flights">Book a flight</Link> or{' '}
          <Link className="text-blue-600" to="/stays">a stay</Link> and it will show here.
        </p>
      )}

      <ol className="mt-6 space-y-6">
        {data?.days.map((d) => (
          <li key={d.date}>
            <h2 className="sticky top-0 bg-gray-50 py-1 text-lg font-semibold">{dayHeading(d.date)}</h2>
            <ul className="mt-2 space-y-2">
              {d.events.map((ev, index) => {
                const style = EVENT_STYLES[ev.kind] || { icon: '•', tone: 'border-gray-300' }
                return (
                  <li
                    key={`${ev.booking_id}-${ev.kind}-${index}`}
                    className={`flex gap-3 rounded-lg border-l-4 bg-white p-3 shadow ${style.tone} ${ev.status === 'cancelled' ? 'opacity-60' : ''}`}
                  >
                    <span className="w-12 shrink-0 font-mono text-sm text-gray-600">{clock(ev.at)}</span>
                    <span className="text-xl" aria-hidden="true">{style.icon}</span>
                    <div className="min-w-0">
                      <p className="font-medium">{ev.title}</p>
                      <p className="text-sm text-gray-600">
                        {[ev.detail, ev.confirmation_number && `Ref ${ev.confirmation_number}`, ev.trip && !tripId && ev.trip.title, label(ev.status)]
                          .filter(Boolean)
                          .join(' · ')}
                      </p>
                    </div>
                  </li>
                )
              })}
            </ul>
          </li>
        ))}
      </ol>
    </div>
  )
}
