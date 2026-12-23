import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api, { errorMessage } from '../api'
import HolidayPanel from '../components/HolidayPanel'
import WeatherPanel from '../components/WeatherPanel'
import { ITINERARY_BLOCKS, PACES, TRIP_STATUS } from '../constants'
import { dateRange, formatDate } from '../format'
import useTripHolidays from '../hooks/useTripHolidays'
import useTripWeather from '../hooks/useTripWeather'

const inputClass = 'rounded border px-3 py-2'
const smallButton = 'rounded border px-2 py-1 text-sm hover:bg-gray-100 disabled:opacity-60'

function StopRow({ item, days, disabled, onMove, onRemove }) {
  return (
    <li className="flex flex-wrap items-center justify-between gap-2 py-2">
      <div>
        <p className="font-medium">{item.name}</p>
        <p className="text-xs text-gray-500">
          {item.destination}
          {item.tags.length > 0 && ` · ${item.tags.join(', ')}`}
        </p>
      </div>
      <div className="flex items-center gap-1">
        <select
          className="rounded border px-2 py-1 text-sm"
          value=""
          disabled={disabled}
          aria-label={`Move ${item.name}`}
          onChange={(e) => onMove(item, e.target.value)}
        >
          <option value="">Move to...</option>
          {days.map((day) => (
            <optgroup key={day.day_number} label={`Day ${day.day_number}`}>
              {Object.entries(ITINERARY_BLOCKS).map(([block, label]) => (
                <option key={block} value={`${day.day_number}:${block}`}>{label}</option>
              ))}
            </optgroup>
          ))}
        </select>
        <button className={smallButton} disabled={disabled} onClick={() => onRemove(item)}>Remove</button>
      </div>
    </li>
  )
}

export default function TripItinerary() {
  const { id } = useParams()
  const [trip, setTrip] = useState(null)
  const [plan, setPlan] = useState(null)
  const [pace, setPace] = useState('moderate')
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [add, setAdd] = useState({ attraction_id: '', day_number: '1', block: 'morning' })
  const [flashDay, setFlashDay] = useState(null)
  const flashTimer = useRef(null)
  const { holidays, unavailable, loading: holidaysLoading, retry: retryHolidays } = useTripHolidays(id, Boolean(trip?.start_date))
  const weather = useTripWeather(id, Boolean(trip?.start_date))

  useEffect(() => () => clearTimeout(flashTimer.current), [])

  useEffect(() => {
    Promise.all([api.get(`/my-trips/${id}`), api.get(`/my-trips/${id}/itinerary`)])
      .then(([tripRes, planRes]) => {
        setTrip(tripRes.data)
        setPlan(planRes.data)
      })
      .catch((err) => setError(errorMessage(err)))
      .finally(() => setLoading(false))
  }, [id])

  async function run(request) {
    setBusy(true)
    setError('')
    setNotice('')

    try {
      const res = await request()
      setPlan(res.data)
      if (res.data.ai_service_available === false) {
        setNotice('The route planner is unavailable right now, so stops were spread over the days without optimising the route.')
      }
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  const base = `/my-trips/${id}/itinerary`

  // Scroll to a day and highlight it for a moment.
  function jumpToDay(dayNumber) {
    document.getElementById(`day-${dayNumber}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    setFlashDay(dayNumber)
    clearTimeout(flashTimer.current)
    flashTimer.current = setTimeout(() => setFlashDay(null), 2000)
  }

  function generate() {
    if (plan.days.length > 0 && !window.confirm('This replaces the current itinerary, including any edits you made. Continue?')) return
    run(() => api.post(`${base}/generate`, { pace }))
  }

  function move(item, target) {
    if (!target) return
    const [day_number, block] = target.split(':')
    run(() => api.patch(`${base}/items/${item.id}`, { day_number: Number(day_number), block }))
  }

  async function addStop(e) {
    e.preventDefault()
    await run(() => api.post(`${base}/items`, {
      attraction_id: Number(add.attraction_id),
      day_number: Number(add.day_number),
      block: add.block,
    }))
    setAdd((current) => ({ ...current, attraction_id: '' }))
  }

  if (loading) return <p className="p-6 text-gray-600">Loading...</p>
  if (!trip) return <p className="p-6 text-red-700">{error || 'Trip not found.'}</p>

  const status = TRIP_STATUS[trip.status]
  const hasPlan = plan.days.length > 0

  return (
    <div className="mx-auto max-w-5xl p-6">
      <Link className="text-blue-600" to="/my-trips">&larr; Back to my trips</Link>

      <div className="mt-2 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-3xl font-bold">{trip.title}</h1>
          <p className="mt-1 text-gray-600">
            {dateRange(trip)} · {trip.travelers} {trip.travelers === 1 ? 'traveler' : 'travelers'} · {trip.destinations.map((d) => d.name).join(' → ')}
          </p>
        </div>
        <div className="flex items-center gap-2">
          <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${status.className}`}>{status.label}</span>
          <Link className="rounded border px-3 py-1.5 text-sm hover:bg-gray-100" to={`/my-trips/${trip.id}/map`}>Map</Link>
          <Link className="rounded border px-3 py-1.5 text-sm hover:bg-gray-100" to={`/my-trips/${trip.id}/edit`}>Edit trip</Link>
        </div>
      </div>

      {error && <p className="mt-4 rounded bg-red-50 p-2 text-red-700">{error}</p>}
      {notice && <p className="mt-4 rounded bg-amber-50 p-2 text-amber-800">{notice}</p>}
      {plan.stale && (
        <p className="mt-4 rounded bg-amber-50 p-2 text-amber-800">
          The trip dates or destinations changed after this itinerary was built. Regenerate it to match.
        </p>
      )}

      <section className="mt-6 rounded-xl bg-white p-4 shadow">
        {!trip.start_date ? (
          <p className="text-gray-700">
            Add start and end dates to this trip to build an itinerary.{' '}
            <Link className="text-blue-600" to={`/my-trips/${trip.id}/edit`}>Edit trip</Link>
          </p>
        ) : (
          <div className="flex flex-wrap items-end gap-3">
            <label className="text-sm">
              Pace
              <select className={`${inputClass} mt-1 block capitalize`} value={pace} onChange={(e) => setPace(e.target.value)}>
                {PACES.map((p) => (
                  <option key={p} value={p}>{p}</option>
                ))}
              </select>
            </label>
            <button className="rounded bg-blue-600 px-4 py-2 font-semibold text-white disabled:opacity-60" disabled={busy} onClick={generate}>
              {busy ? 'Working...' : hasPlan ? 'Regenerate whole trip' : 'Generate itinerary'}
            </button>
            <p className="text-sm text-gray-500">Relaxed plans 3 stops a day, moderate 5, packed 7.</p>
          </div>
        )}
      </section>

      {trip.start_date && (
        <HolidayPanel
          holidays={holidays}
          unavailable={unavailable}
          loading={holidaysLoading}
          canJump={hasPlan}
          onJump={jumpToDay}
          onRetry={retryHolidays}
        />
      )}

      {trip.start_date && (
        <WeatherPanel
          days={weather.days}
          destinations={weather.destinations}
          unavailable={weather.unavailable}
          loading={weather.loading}
          onRetry={weather.retry}
        />
      )}

      {hasPlan && (
        <>
          <ul className="mt-6 space-y-4">
            {plan.days.map((day) => {
              const empty = !day.morning.length && !day.afternoon.length && !day.evening.length

              const dayHolidays = holidays.filter((h) => h.day_number === day.day_number)

              return (
                <li
                  key={day.id}
                  id={`day-${day.day_number}`}
                  className={`scroll-mt-24 rounded-xl bg-white p-4 shadow transition-shadow ${flashDay === day.day_number ? 'ring-2 ring-blue-500' : ''}`}
                >
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-xl font-semibold">
                      Day {day.day_number}
                      {day.date && <span className="ml-2 text-base font-normal text-gray-500">{formatDate(day.date)}</span>}
                    </h2>
                    {dayHolidays.length > 0 && (
                      <div className="flex w-full flex-wrap gap-2">
                        {dayHolidays.map((h) => (
                          <span key={`${h.country_code}-${h.name}`} className="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                            🎉 {h.name} · {h.country}
                          </span>
                        ))}
                      </div>
                    )}
                    <div className="flex items-center gap-3 text-sm text-gray-600">
                      {day.distance_km > 0 && <span>About {day.distance_km} km between stops</span>}
                      <button
                        className={smallButton}
                        disabled={busy || empty}
                        onClick={() => run(() => api.post(`${base}/days/${day.day_number}/regenerate`))}
                      >
                        Regenerate day
                      </button>
                    </div>
                  </div>

                  {empty ? (
                    <p className="mt-3 text-sm text-gray-500">Nothing planned. Add a stop below.</p>
                  ) : (
                    <div className="mt-3 grid gap-4 md:grid-cols-3">
                      {Object.entries(ITINERARY_BLOCKS).map(([block, label]) => (
                        <div key={block}>
                          <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">{label}</p>
                          {day[block].length === 0 ? (
                            <p className="py-2 text-sm text-gray-400">Free time</p>
                          ) : (
                            <ul className="divide-y">
                              {day[block].map((item) => (
                                <StopRow
                                  key={item.id}
                                  item={item}
                                  days={plan.days}
                                  disabled={busy}
                                  onMove={move}
                                  onRemove={(it) => run(() => api.delete(`${base}/items/${it.id}`))}
                                />
                              ))}
                            </ul>
                          )}
                        </div>
                      ))}
                    </div>
                  )}
                </li>
              )
            })}
          </ul>

          <form onSubmit={addStop} className="mt-6 flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 shadow">
            <label className="text-sm">
              Add a stop
              <select
                className={`${inputClass} mt-1 block`}
                value={add.attraction_id}
                onChange={(e) => setAdd({ ...add, attraction_id: e.target.value })}
                required
              >
                <option value="">Choose an attraction</option>
                {plan.attractions.map((a) => (
                  <option key={a.id} value={a.id}>{a.name} ({a.destination})</option>
                ))}
              </select>
            </label>
            <label className="text-sm">
              Day
              <select className={`${inputClass} mt-1 block`} value={add.day_number} onChange={(e) => setAdd({ ...add, day_number: e.target.value })}>
                {plan.days.map((d) => (
                  <option key={d.id} value={d.day_number}>Day {d.day_number}</option>
                ))}
              </select>
            </label>
            <label className="text-sm">
              Time of day
              <select className={`${inputClass} mt-1 block`} value={add.block} onChange={(e) => setAdd({ ...add, block: e.target.value })}>
                {Object.entries(ITINERARY_BLOCKS).map(([block, label]) => (
                  <option key={block} value={block}>{label}</option>
                ))}
              </select>
            </label>
            <button className="rounded border px-4 py-2 hover:bg-gray-100 disabled:opacity-60" disabled={busy}>Add stop</button>
          </form>
        </>
      )}
    </div>
  )
}
