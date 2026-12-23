import { Fragment, useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api, { errorMessage } from '../api'
import { ITINERARY_BLOCKS } from '../constants'
import { formatDate } from '../format'
import useLeaflet from '../useLeaflet'

const MODES = { walking: 'Walking', cycling: 'Cycling', driving: 'Driving' }
const DAY_COLORS = ['#2563eb', '#dc2626', '#16a34a', '#9333ea', '#ea580c', '#0891b2', '#ca8a04', '#db2777']
const dayColor = (dayNumber) => DAY_COLORS[(dayNumber - 1) % DAY_COLORS.length]

function duration(minutes) {
  const hours = Math.floor(minutes / 60)
  return hours > 0 ? `${hours} h ${minutes % 60} min` : `${minutes} min`
}

// Leaflet reads a string as HTML, so names go in as plain text.
function tooltipText(text) {
  const span = document.createElement('span')
  span.textContent = text
  return span
}

export default function TripMapPage() {
  const { id } = useParams()
  const L = useLeaflet()
  const mapElement = useRef(null)
  const map = useRef(null)
  const layer = useRef(null)
  const [title, setTitle] = useState('')
  const [mode, setMode] = useState('walking')
  const [data, setData] = useState(null)
  const [reload, setReload] = useState(0)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [target, setTarget] = useState({ day_number: '1', block: 'afternoon' })

  useEffect(() => {
    api
      .get(`/my-trips/${id}`)
      .then((res) => setTitle(res.data.title))
      .catch((err) => setError(errorMessage(err)))
  }, [id])

  useEffect(() => {
    let ignore = false

    api
      .get(`/my-trips/${id}/map`, { params: { mode } })
      .then((res) => {
        if (ignore) return
        setError('')
        setData(res.data)
      })
      .catch((err) => {
        if (!ignore) setError(errorMessage(err))
      })

    return () => {
      ignore = true
    }
  }, [id, mode, reload])

  useEffect(() => {
    if (!L || !mapElement.current || map.current) return
    // The mouse wheel scrolls the page, not the map, until the traveler clicks into the map.
    const m = L.map(mapElement.current, { scrollWheelZoom: false }).setView([20, 0], 2)
    m.on('focus', () => m.scrollWheelZoom.enable())
    m.on('blur', () => m.scrollWheelZoom.disable())
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors',
    }).addTo(m)
    layer.current = L.layerGroup().addTo(m)
    map.current = m
  }, [L])

  useEffect(() => {
    if (!L || !map.current || !data) return
    layer.current.clearLayers()

    const stopPoints = []
    const otherPoints = []

    data.places.forEach((place) => {
      const point = [place.latitude, place.longitude]
      otherPoints.push(point)
      L.circleMarker(point, { radius: 6, color: place.is_food ? '#ea580c' : '#6b7280', fillOpacity: 0.7 })
        .addTo(layer.current)
        .bindTooltip(tooltipText(place.is_food ? `🍴 ${place.name}` : place.name))
    })

    data.hotels.forEach((hotel) => {
      const point = [hotel.latitude, hotel.longitude]
      otherPoints.push(point)
      L.marker(point, { icon: L.divIcon({ className: '', html: '<span style="font-size:20px">🏨</span>', iconSize: [24, 24] }) })
        .addTo(layer.current)
        .bindTooltip(tooltipText(`${hotel.name} · $${Math.round(hotel.price_per_night)} per night`))
    })

    data.days.forEach((day) => {
      const color = dayColor(day.day_number)
      const points = day.stops.map((stop) => [stop.latitude, stop.longitude])
      stopPoints.push(...points)

      if (points.length > 1) {
        L.polyline(points, { color, weight: 4, opacity: 0.8 }).addTo(layer.current)
      }

      day.stops.forEach((stop, index) => {
        const icon = L.divIcon({
          className: '',
          iconSize: [24, 24],
          html: `<span class="flex h-6 w-6 items-center justify-center rounded-full border-2 border-white text-xs font-bold text-white shadow" style="background:${color}">${index + 1}</span>`,
        })
        L.marker([stop.latitude, stop.longitude], { icon })
          .addTo(layer.current)
          .bindTooltip(tooltipText(`Day ${day.day_number}: ${stop.name}`))
      })
    })

    const fitTo = stopPoints.length > 0 ? stopPoints : otherPoints
    if (fitTo.length === 1) {
      map.current.setView(fitTo[0], 13)
    } else if (fitTo.length > 1) {
      map.current.fitBounds(L.latLngBounds(fitTo).pad(0.2))
    }
  }, [L, data])

  // Saving a place to the trip is the itinerary's "add a stop".
  async function savePlace(place) {
    setBusy(true)
    setError('')

    try {
      await api.post(`/my-trips/${id}/itinerary/items`, {
        attraction_id: place.id,
        day_number: Number(target.day_number),
        block: target.block,
      })
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  const hasDays = data && data.days.length > 0

  return (
    <div className="mx-auto max-w-6xl p-6">
      <Link className="text-blue-600" to={`/my-trips/${id}/itinerary`}>&larr; Back to itinerary</Link>

      <div className="mt-2 flex flex-wrap items-end justify-between gap-3">
        <h1 className="text-3xl font-bold">Trip map{title && `: ${title}`}</h1>
        <div className="flex gap-1" role="group" aria-label="Travel mode">
          {Object.entries(MODES).map(([value, label]) => (
            <button
              key={value}
              type="button"
              onClick={() => setMode(value)}
              className={`rounded border px-3 py-1.5 text-sm ${mode === value ? 'border-blue-600 bg-blue-600 text-white' : 'hover:bg-gray-100'}`}
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {error && <p className="mt-4 rounded bg-red-50 p-2 text-red-700">{error}</p>}

      <div className="mt-4 grid gap-4 lg:grid-cols-3">
        <div className="lg:col-span-2">
          <div ref={mapElement} className="h-[28rem] rounded-xl shadow" />
          <p className="mt-2 text-xs text-gray-600">
            Numbered circles are your stops, coloured by day. Grey dots are places you have not added yet, orange dots are
            food spots, and 🏨 are hotels. Lines join each day's stops in order.
          </p>
          {data?.estimated && (
            <p className="mt-1 text-xs text-gray-600">Travel times are estimates from the distance between stops.</p>
          )}
        </div>

        <div className="space-y-4">
          {!data ? (
            <p className="text-gray-600">Loading...</p>
          ) : (
            <>
              {!hasDays && (
                <p className="rounded-xl bg-white p-3 text-sm text-gray-700 shadow">
                  This trip has no itinerary yet.{' '}
                  <Link className="text-blue-600" to={`/my-trips/${id}/itinerary`}>Generate one</Link> to see routes.
                </p>
              )}

              {data.days.map((day) => (
                <section key={day.day_number} className="rounded-xl bg-white p-3 shadow">
                  <h2 className="flex items-center gap-2 font-semibold">
                    <span className="h-3 w-3 rounded-full" style={{ background: dayColor(day.day_number) }} />
                    Day {day.day_number}
                    {day.date && <span className="text-sm font-normal text-gray-500">{formatDate(day.date)}</span>}
                  </h2>

                  {day.stops.length === 0 ? (
                    <p className="mt-1 text-sm text-gray-500">No stops with a location.</p>
                  ) : (
                    <ol className="mt-2 text-sm">
                      {day.stops.map((stop, index) => (
                        <Fragment key={stop.id}>
                          <li>{index + 1}. {stop.name}</li>
                          {day.legs[index] && (
                            <li className="ml-4 text-xs text-gray-500">
                              ↓ {day.legs[index].distance_km} km · {duration(day.legs[index].minutes)}
                            </li>
                          )}
                        </Fragment>
                      ))}
                    </ol>
                  )}

                  {day.legs.length > 0 && (
                    <p className="mt-2 text-xs font-medium text-gray-700">
                      Total {day.total_km} km · {duration(day.total_minutes)} {MODES[mode].toLowerCase()}
                    </p>
                  )}
                </section>
              ))}

              {hasDays && (
                <section className="rounded-xl bg-white p-3 shadow">
                  <h2 className="font-semibold">Save a place to your trip</h2>
                  <div className="mt-2 flex flex-wrap gap-2 text-sm">
                    <select
                      className="rounded border px-2 py-1"
                      aria-label="Day"
                      value={target.day_number}
                      onChange={(e) => setTarget({ ...target, day_number: e.target.value })}
                    >
                      {data.days.map((d) => (
                        <option key={d.day_number} value={d.day_number}>Day {d.day_number}</option>
                      ))}
                    </select>
                    <select
                      className="rounded border px-2 py-1"
                      aria-label="Time of day"
                      value={target.block}
                      onChange={(e) => setTarget({ ...target, block: e.target.value })}
                    >
                      {Object.entries(ITINERARY_BLOCKS).map(([block, label]) => (
                        <option key={block} value={block}>{label}</option>
                      ))}
                    </select>
                  </div>

                  {data.places.length === 0 ? (
                    <p className="mt-2 text-sm text-gray-500">Every place is already in your itinerary.</p>
                  ) : (
                    <ul className="mt-2 max-h-72 divide-y overflow-y-auto text-sm">
                      {data.places.map((place) => (
                        <li key={place.id} className="flex items-center justify-between gap-2 py-1.5">
                          <span>{place.is_food && '🍴 '}{place.name}</span>
                          <button
                            className="rounded border px-2 py-0.5 hover:bg-gray-100 disabled:opacity-60"
                            disabled={busy}
                            onClick={() => savePlace(place)}
                          >
                            Add
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}
                </section>
              )}
            </>
          )}
        </div>
      </div>
    </div>
  )
}
