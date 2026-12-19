import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import api, { errorMessage } from '../api'

const inputClass = 'mt-1 w-full rounded border px-3 py-2'
const smallButton = 'rounded border px-2 py-1 text-sm hover:bg-gray-100 disabled:opacity-40'

export default function TripForm() {
  const { id } = useParams()
  const editing = Boolean(id)
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const preset = searchParams.get('destination')

  const [destinations, setDestinations] = useState([])
  const [form, setForm] = useState({ title: '', start_date: '', end_date: '', travelers: '2' })
  const [stops, setStops] = useState([]) // destination ids, in travel order
  const [pick, setPick] = useState('')
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    const requests = [api.get('/destinations', { params: { per_page: 50 } })]
    if (id) requests.push(api.get(`/my-trips/${id}`))

    Promise.all(requests)
      .then(([destinationRes, tripRes]) => {
        setDestinations(destinationRes.data.data)

        if (tripRes) {
          const trip = tripRes.data
          setForm({
            title: trip.title,
            start_date: trip.start_date ?? '',
            end_date: trip.end_date ?? '',
            travelers: String(trip.travelers),
          })
          setStops(trip.destinations.map((d) => d.id))
        } else if (preset) {
          setStops([Number(preset)])
        }
      })
      .catch((err) => setError(errorMessage(err)))
      .finally(() => setLoading(false))
  }, [id, preset])

  const byId = Object.fromEntries(destinations.map((d) => [d.id, d]))
  const available = destinations.filter((d) => !stops.includes(d.id))
  const dayCount =
    form.start_date && form.end_date && form.end_date >= form.start_date
      ? Math.round((new Date(form.end_date) - new Date(form.start_date)) / 86400000) + 1
      : null

  function update(field) {
    return (e) => setForm({ ...form, [field]: e.target.value })
  }

  function addStop() {
    if (!pick) return
    setStops([...stops, Number(pick)])
    setPick('')
  }

  function moveStop(index, delta) {
    const next = [...stops]
    ;[next[index], next[index + delta]] = [next[index + delta], next[index]]
    setStops(next)
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setError('')

    if (stops.length === 0) {
      setError('Add at least one destination to the trip.')
      return
    }

    setSaving(true)
    const payload = {
      title: form.title,
      start_date: form.start_date || null,
      end_date: form.end_date || null,
      travelers: Number(form.travelers),
      destination_ids: stops,
    }

    try {
      if (editing) {
        await api.put(`/my-trips/${id}`, payload)
        navigate('/my-trips')
      } else {
        const res = await api.post('/my-trips', payload)
        navigate(`/my-trips/${res.data.id}/itinerary`)
      }
    } catch (err) {
      setError(errorMessage(err))
      setSaving(false)
    }
  }

  if (loading) return <p className="p-6 text-gray-600">Loading...</p>

  return (
    <div className="mx-auto max-w-2xl p-6">
      <Link className="text-blue-600" to="/my-trips">&larr; Back to my trips</Link>
      <h1 className="mt-2 text-3xl font-bold">{editing ? 'Edit trip' : 'New trip'}</h1>

      {error && <p className="mt-4 rounded bg-red-50 p-2 text-red-700">{error}</p>}

      <form onSubmit={handleSubmit} className="mt-6 space-y-4 rounded-xl bg-white p-5 shadow">
        <label className="block text-sm">
          Title
          <input className={inputClass} value={form.title} onChange={update('title')} maxLength={100} required />
        </label>

        <div className="grid gap-3 sm:grid-cols-3">
          <label className="block text-sm">
            Start date
            <input className={inputClass} type="date" value={form.start_date} onChange={update('start_date')} required={Boolean(form.end_date)} />
          </label>
          <label className="block text-sm">
            End date
            <input className={inputClass} type="date" min={form.start_date || undefined} value={form.end_date} onChange={update('end_date')} required={Boolean(form.start_date)} />
          </label>
          <label className="block text-sm">
            Travelers
            <input className={inputClass} type="number" min="1" max="20" value={form.travelers} onChange={update('travelers')} required />
          </label>
        </div>
        <p className="-mt-2 text-sm text-gray-500">
          {dayCount ? `${dayCount} days. ` : ''}Dates are optional while you are still deciding, but an itinerary needs them.
        </p>

        <div>
          <p className="text-sm">Destinations, in travel order</p>
          {stops.length === 0 ? (
            <p className="mt-1 text-sm text-gray-500">No stops yet.</p>
          ) : (
            <ol className="mt-1 space-y-2">
              {stops.map((stopId, index) => (
                <li key={stopId} className="flex items-center justify-between gap-2 rounded border px-3 py-2">
                  <span>
                    <span className="mr-2 text-gray-500">{index + 1}.</span>
                    {byId[stopId] ? `${byId[stopId].name}, ${byId[stopId].country}` : 'Destination'}
                  </span>
                  <span className="flex gap-1">
                    <button type="button" className={smallButton} disabled={index === 0} onClick={() => moveStop(index, -1)} aria-label="Move up">↑</button>
                    <button type="button" className={smallButton} disabled={index === stops.length - 1} onClick={() => moveStop(index, 1)} aria-label="Move down">↓</button>
                    <button type="button" className={smallButton} onClick={() => setStops(stops.filter((s) => s !== stopId))}>Remove</button>
                  </span>
                </li>
              ))}
            </ol>
          )}

          {stops.length < 10 && available.length > 0 && (
            <div className="mt-2 flex gap-2">
              <select className="w-full rounded border px-3 py-2" value={pick} onChange={(e) => setPick(e.target.value)} aria-label="Add a destination">
                <option value="">Add a destination</option>
                {available.map((d) => (
                  <option key={d.id} value={d.id}>{d.name}, {d.country}</option>
                ))}
              </select>
              <button type="button" className="rounded border px-4 py-2 hover:bg-gray-100 disabled:opacity-40" disabled={!pick} onClick={addStop}>Add</button>
            </div>
          )}
        </div>

        <button className="rounded bg-blue-600 px-4 py-2 font-semibold text-white disabled:opacity-60" disabled={saving}>
          {saving ? 'Saving...' : editing ? 'Save changes' : 'Create trip'}
        </button>
      </form>
    </div>
  )
}
