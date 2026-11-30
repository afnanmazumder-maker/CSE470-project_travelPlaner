import { useEffect, useState } from 'react'
import api, { errorMessage } from '../api'
import FloatingNotice from '../components/FloatingNotice'
import TravelTabs from '../components/TravelTabs'
import { money } from '../format'
import { day, label } from '../travelFormat'

const inputClass = 'mt-1 w-full rounded border px-3 py-2'
const TYPES = ['hotel', 'hostel', 'apartment', 'guesthouse', 'resort']
const AMENITIES = ['wifi', 'breakfast', 'pool', 'gym', 'parking', 'air_conditioning', 'kitchen', 'airport_shuttle', 'spa', 'laundry']

const EMPTY_STAY = {
  destination_id: '', name: '', property_type: 'hotel', price_per_night: '', latitude: '', longitude: '', address: '',
  amenities: ['wifi'], description: '', total_rooms: 10, max_guests_per_room: 2, free_cancellation_days: 2, refundable: true,
  tax_percent: 10, cleaning_fee: 0, check_in_time: '14:00', check_out_time: '11:00', pay_at_property: false,
}

function toForm(stay) {
  return {
    ...EMPTY_STAY,
    ...Object.fromEntries(Object.keys(EMPTY_STAY).map((key) => [key, stay[key] ?? stay.policy?.[key] ?? EMPTY_STAY[key]])),
    destination_id: String(stay.destination_id),
    free_cancellation_days: stay.policy.free_cancellation_days ?? 2,
    refundable: stay.policy.refundable,
    pay_at_property: stay.policy.pay_at_property,
  }
}

function toPayload(form) {
  const { refundable, ...rest } = form
  return {
    ...rest,
    destination_id: Number(form.destination_id),
    price_per_night: Number(form.price_per_night),
    latitude: Number(form.latitude),
    longitude: Number(form.longitude),
    total_rooms: Number(form.total_rooms),
    max_guests_per_room: Number(form.max_guests_per_room),
    free_cancellation_days: refundable ? Number(form.free_cancellation_days) : null,
    tax_percent: Number(form.tax_percent),
    cleaning_fee: Number(form.cleaning_fee),
    description: form.description || null,
  }
}

function BecomeAgent({ onDone }) {
  const [form, setForm] = useState({ agency_name: '', license_no: '', phone: '' })
  const [error, setError] = useState('')

  async function submit(e) {
    e.preventDefault()
    setError('')
    try {
      await api.post('/agent/profile', { ...form, phone: form.phone || null })
      onDone()
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  return (
    <form onSubmit={submit} className="mt-6 max-w-xl space-y-3 rounded-lg bg-white p-4 shadow">
      <h2 className="text-xl font-semibold">Become a travel agent</h2>
      <p className="text-sm text-gray-600">
        Travel agents list stays with their own prices, rooms and cancellation rules. Your stays appear in the stay search
        as soon as you save them, and you can see who booked them.
      </p>
      <label className="block text-sm">Agency name<input className={inputClass} required maxLength={120} value={form.agency_name} onChange={(e) => setForm({ ...form, agency_name: e.target.value })} /></label>
      <label className="block text-sm">Licence number<input className={inputClass} required maxLength={60} value={form.license_no} onChange={(e) => setForm({ ...form, license_no: e.target.value })} /></label>
      <label className="block text-sm">Phone (optional)<input className={inputClass} maxLength={30} value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></label>
      {error && <p className="rounded bg-red-50 p-2 text-sm text-red-700">{error}</p>}
      <button className="rounded bg-blue-600 px-4 py-2 font-semibold text-white">Register as an agent</button>
    </form>
  )
}

// R10: the Travel Agent's page: list stays with their policy and rooms, and see their bookings.
export default function AgentListings() {
  const [profile, setProfile] = useState(null)
  const [destinations, setDestinations] = useState([])
  const [stays, setStays] = useState([])
  const [bookings, setBookings] = useState([])
  const [form, setForm] = useState(EMPTY_STAY)
  const [editingId, setEditingId] = useState(null)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const [reload, setReload] = useState(0)

  useEffect(() => {
    api.get('/agent/profile').then((res) => setProfile(res.data)).catch((err) => setError(errorMessage(err)))
    api.get('/destinations', { params: { per_page: 50 } }).then((res) => setDestinations(res.data.data)).catch(() => {})
  }, [reload])

  useEffect(() => {
    if (!profile?.is_agent) return
    Promise.all([api.get('/agent/stays'), api.get('/agent/bookings')])
      .then(([stayRes, bookingRes]) => {
        setStays(stayRes.data)
        setBookings(bookingRes.data)
      })
      .catch((err) => setError(errorMessage(err)))
  }, [profile, reload])

  const set = (name) => (e) => setForm({ ...form, [name]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })

  function chooseDestination(e) {
    const d = destinations.find((x) => String(x.id) === e.target.value)
    setForm({ ...form, destination_id: e.target.value, latitude: d?.latitude ?? '', longitude: d?.longitude ?? '' })
  }

  function toggleAmenity(amenity) {
    setForm({
      ...form,
      amenities: form.amenities.includes(amenity) ? form.amenities.filter((a) => a !== amenity) : [...form.amenities, amenity],
    })
  }

  function edit(stay) {
    setEditingId(stay.id)
    setForm(toForm(stay))
    window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' })
  }

  function reset() {
    setEditingId(null)
    setForm(EMPTY_STAY)
  }

  async function save(e) {
    e.preventDefault()
    setError('')
    try {
      if (editingId) {
        await api.put(`/agent/stays/${editingId}`, toPayload(form))
        setNotice(`Saved ${form.name}.`)
      } else {
        await api.post('/agent/stays', toPayload(form))
        setNotice(`Listed ${form.name}. It now appears in the stay search.`)
      }
      reset()
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  async function remove(stay) {
    if (!window.confirm(`Remove ${stay.name} from your listings?`)) return
    try {
      await api.delete(`/agent/stays/${stay.id}`)
      setNotice(`Removed ${stay.name}.`)
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  function becameAgent() {
    setNotice('You are now a travel agent. Add your first stay below.')
    setReload((n) => n + 1)
  }

  return (
    <div className="mx-auto max-w-6xl p-6">
      <TravelTabs />
      <h1 className="text-3xl font-bold">My stay listings</h1>
      <p className="text-gray-600">For travel agents: list stays with your prices, rooms and cancellation rules.</p>

      <FloatingNotice notice={notice} error={error} setNotice={setNotice} setError={setError} />

      {profile && !profile.is_agent && <BecomeAgent onDone={becameAgent} />}

      {profile?.is_agent && (
        <>
          <p className="mt-2 text-sm text-gray-500">{profile.profile?.agency_name} · licence {profile.profile?.license_no}</p>

          <section className="mt-6 overflow-x-auto rounded-lg bg-white shadow">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-left text-xs uppercase text-gray-500">
                <tr><th className="p-3">Stay</th><th className="p-3">Price</th><th className="p-3">Rooms</th><th className="p-3">Cancellation</th><th className="p-3">Bookings</th><th className="p-3" /></tr>
              </thead>
              <tbody className="divide-y">
                {stays.length === 0 && <tr><td className="p-3 text-gray-600" colSpan="6">No listings yet.</td></tr>}
                {stays.map((s) => (
                  <tr key={s.id}>
                    <td className="p-3"><p className="font-medium">{s.name}</p><p className="text-gray-500">{s.property_type} · {s.destination?.name}</p></td>
                    <td className="p-3">{money(s.price_per_night)} / night</td>
                    <td className="p-3">{s.policy.total_rooms} rooms · {s.rooms_booked_tonight} booked tonight</td>
                    <td className="p-3">{s.policy.refundable ? `Free until ${s.policy.free_cancellation_days} days before` : 'Non-refundable'}</td>
                    <td className="p-3">{s.upcoming_bookings} upcoming</td>
                    <td className="whitespace-nowrap p-3">
                      <button className="rounded bg-blue-600 px-3 py-1 font-semibold text-white" onClick={() => edit(s)}>Edit</button>
                      <button className="ml-2 text-red-700" onClick={() => remove(s)}>Remove</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </section>

          <h2 className="mt-8 text-2xl font-semibold">Bookings of my stays</h2>
          <section className="mt-3 overflow-x-auto rounded-lg bg-white shadow">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-left text-xs uppercase text-gray-500">
                <tr><th className="p-3">Stay</th><th className="p-3">Guest</th><th className="p-3">Dates</th><th className="p-3">Rooms</th><th className="p-3">Total</th><th className="p-3">Status</th></tr>
              </thead>
              <tbody className="divide-y">
                {bookings.length === 0 && <tr><td className="p-3 text-gray-600" colSpan="6">No bookings yet.</td></tr>}
                {bookings.map((b) => (
                  <tr key={b.booking_id}>
                    <td className="p-3">{b.stay}</td>
                    <td className="p-3">{b.guest_name}{b.confirmation_number ? ` · ref ${b.confirmation_number}` : ''}</td>
                    <td className="p-3">{day(b.check_in)} – {day(b.check_out)}</td>
                    <td className="p-3">{b.rooms} · {b.guests} guests</td>
                    <td className="p-3">{money(b.total)}</td>
                    <td className="p-3">{label(b.status)}{b.cancellation_fee !== null ? ` (fee ${money(b.cancellation_fee)})` : ''}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </section>

          <h2 className="mt-8 text-2xl font-semibold">{editingId ? `Edit ${form.name}` : 'Add a stay'}</h2>
          <form onSubmit={save} className="mt-3 grid gap-3 rounded-lg bg-white p-4 shadow sm:grid-cols-2 lg:grid-cols-4">
            <label className="text-sm sm:col-span-2">Name<input className={inputClass} required maxLength={120} value={form.name} onChange={set('name')} /></label>
            <label className="text-sm">Destination
              <select className={inputClass} required value={form.destination_id} onChange={chooseDestination}>
                <option value="">Choose</option>
                {destinations.map((d) => <option key={d.id} value={d.id}>{d.name}, {d.country}</option>)}
              </select>
            </label>
            <label className="text-sm">Type
              <select className={inputClass} value={form.property_type} onChange={set('property_type')}>
                {TYPES.map((t) => <option key={t} value={t}>{t}</option>)}
              </select>
            </label>
            <label className="text-sm sm:col-span-2">Address<input className={inputClass} required maxLength={255} value={form.address} onChange={set('address')} /></label>
            <label className="text-sm">Latitude<input className={inputClass} required type="number" step="0.000001" value={form.latitude} onChange={set('latitude')} /></label>
            <label className="text-sm">Longitude<input className={inputClass} required type="number" step="0.000001" value={form.longitude} onChange={set('longitude')} /></label>
            <label className="text-sm">Price per night ($)<input className={inputClass} required type="number" min="5" max="5000" step="0.01" value={form.price_per_night} onChange={set('price_per_night')} /></label>
            <label className="text-sm">Rooms to sell<input className={inputClass} required type="number" min="1" max="500" value={form.total_rooms} onChange={set('total_rooms')} /></label>
            <label className="text-sm">Guests per room<input className={inputClass} required type="number" min="1" max="10" value={form.max_guests_per_room} onChange={set('max_guests_per_room')} /></label>
            <label className="text-sm">Tax (%)<input className={inputClass} required type="number" min="0" max="30" step="0.1" value={form.tax_percent} onChange={set('tax_percent')} /></label>
            <label className="text-sm">Cleaning fee per room ($)<input className={inputClass} required type="number" min="0" max="500" value={form.cleaning_fee} onChange={set('cleaning_fee')} /></label>
            <label className="text-sm">Check-in from<input className={inputClass} required type="time" value={form.check_in_time} onChange={set('check_in_time')} /></label>
            <label className="text-sm">Check-out by<input className={inputClass} required type="time" value={form.check_out_time} onChange={set('check_out_time')} /></label>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.refundable} onChange={set('refundable')} /> Free cancellation</label>
            <label className="text-sm">Free until (days before check-in)
              <input className={inputClass} type="number" min="0" max="30" disabled={!form.refundable} value={form.free_cancellation_days} onChange={set('free_cancellation_days')} />
            </label>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.pay_at_property} onChange={set('pay_at_property')} /> Guests pay at the property</label>
            <fieldset className="text-sm sm:col-span-2 lg:col-span-4">
              <legend>Amenities</legend>
              <div className="mt-1 flex flex-wrap gap-2">
                {AMENITIES.map((a) => (
                  <label key={a} className="flex items-center gap-1 rounded border px-2 py-1">
                    <input type="checkbox" checked={form.amenities.includes(a)} onChange={() => toggleAmenity(a)} /> {label(a)}
                  </label>
                ))}
              </div>
            </fieldset>
            <label className="text-sm sm:col-span-2 lg:col-span-4">Description<textarea className={inputClass} rows="2" maxLength={1000} value={form.description} onChange={set('description')} /></label>
            <div className="flex gap-2 sm:col-span-2 lg:col-span-4">
              <button className="rounded bg-blue-600 px-4 py-2 font-semibold text-white">{editingId ? 'Save changes' : 'List this stay'}</button>
              {editingId && <button type="button" className="rounded border px-4 py-2" onClick={reset}>Cancel</button>}
            </div>
          </form>
        </>
      )}
    </div>
  )
}
