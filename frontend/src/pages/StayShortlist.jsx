import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { errorMessage } from '../api'
import FloatingNotice from '../components/FloatingNotice'
import TravelTabs from '../components/TravelTabs'
import { money } from '../format'
import { cancellationText, cancellationTone, HIGHLIGHTS, paymentText, roomsText } from '../stayFormat'
import { clock, day, label } from '../travelFormat'

const inputClass = 'mt-1 w-full rounded border px-3 py-2'
const MAX_COMPARE = 4

function Breakdown({ quote }) {
  return (
    <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
      <dt className="text-gray-600">{roomsText(quote)}</dt>
      <dd className="text-right">{money(quote.room_cost)}</dd>
      {quote.cleaning_fee > 0 && (
        <>
          <dt className="text-gray-600">Cleaning fee</dt>
          <dd className="text-right">{money(quote.cleaning_fee)}</dd>
        </>
      )}
      <dt className="text-gray-600">Taxes ({quote.tax_percent}%)</dt>
      <dd className="text-right">{money(quote.taxes)}</dd>
      <dt className="font-semibold">Total</dt>
      <dd className="text-right font-semibold">{money(quote.total)}</dd>
      <dt className={`col-span-2 text-xs ${quote.available ? 'text-gray-500' : 'font-semibold text-red-700'}`}>
        {quote.rooms_left === 0
          ? 'Fully booked for these dates'
          : quote.available
            ? `${quote.rooms_left} of ${quote.total_rooms} rooms left`
            : `Only ${quote.rooms_left} rooms left; you need ${quote.rooms}`}
      </dt>
    </dl>
  )
}

function BookForm({ item, trips, onBooked, onCancel }) {
  const [form, setForm] = useState({ status: 'planned', confirmation_number: '', budget_id: item.budget_id ? String(item.budget_id) : '' })
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)

  async function submit(e) {
    e.preventDefault()
    setSaving(true)
    setError('')
    try {
      const res = await api.post(`/stays/${item.accommodation_id}/book`, {
        check_in: item.check_in,
        check_out: item.check_out,
        guests: item.guests,
        rooms: item.rooms,
        status: form.status,
        confirmation_number: form.confirmation_number || null,
        budget_id: form.budget_id === '' ? null : Number(form.budget_id),
      })
      onBooked(res.data.booking)
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setSaving(false)
    }
  }

  return (
    <form onSubmit={submit} className="mt-3 grid gap-3 rounded border bg-gray-50 p-3 text-sm sm:grid-cols-3">
      <label>
        Status
        <select className={inputClass} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
          <option value="planned">Planned (not paid yet)</option>
          <option value="confirmed">Confirmed</option>
        </select>
      </label>
      <label>
        Confirmation number
        <input className={inputClass} value={form.confirmation_number} maxLength={40}
          placeholder={form.status === 'confirmed' ? 'From the hotel' : 'Optional'}
          onChange={(e) => setForm({ ...form, confirmation_number: e.target.value })} />
      </label>
      <label>
        Trip
        <select className={inputClass} value={form.budget_id} onChange={(e) => setForm({ ...form, budget_id: e.target.value })}>
          <option value="">No trip</option>
          {trips.filter((t) => t.role !== 'viewer').map((t) => <option key={t.id} value={t.id}>{t.title}</option>)}
        </select>
      </label>
      {error && <p className="rounded bg-red-50 p-2 text-red-700 sm:col-span-3">{error}</p>}
      <div className="flex gap-2 sm:col-span-3">
        <button className="rounded bg-blue-600 px-4 py-2 font-semibold text-white" disabled={saving}>
          {saving ? 'Booking...' : `Book for ${money(item.quote.total)}`}
        </button>
        <button type="button" className="rounded border px-4 py-2" onClick={onCancel}>Cancel</button>
      </div>
    </form>
  )
}

function BookedStay({ item, onChanged, setNotice, setError }) {
  const [editing, setEditing] = useState(null)
  const terms = item.terms

  async function cancel() {
    if (!window.confirm(`${terms.message}\n\nCancel ${item.accommodation.name}?`)) return
    try {
      const res = await api.post(`/stay-bookings/${item.booking_id}/cancel`)
      setNotice(`Cancelled. Charged ${money(res.data.charged)}, refund ${money(res.data.refund)}.`)
      onChanged()
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  async function saveDates() {
    try {
      const res = await api.put(`/stay-bookings/${item.booking_id}/dates`, {
        check_in: editing.check_in, check_out: editing.check_out, guests: Number(editing.guests), rooms: Number(editing.rooms),
      })
      setNotice(`Updated. New total ${money(res.data.quote.total)}; deadlines and reminders follow the new dates.`)
      setEditing(null)
      onChanged()
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  const cancelled = item.booking.status === 'cancelled'

  return (
    <li className={`rounded-lg bg-white p-4 shadow ${cancelled ? 'opacity-70' : ''}`}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="font-semibold">
            {item.accommodation.name}
            <span className={`ml-2 rounded px-2 py-0.5 text-xs ${cancelled ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-800'}`}>{label(item.booking.status)}</span>
          </p>
          <p className="text-sm text-gray-600">
            {item.accommodation.destination?.name} · {day(item.check_in)} to {day(item.check_out)} · {item.rooms} {item.rooms === 1 ? 'room' : 'rooms'} · {item.guests} guests
            {item.booking.budget ? ` · Trip: ${item.booking.budget.title}` : ''}
          </p>
          <p className="mt-1 text-sm">{terms.message}</p>
        </div>
        <div className="text-right">
          <p className="text-lg font-bold">{money(item.total)}</p>
          {item.cancellation_fee !== null && <p className="text-xs text-gray-500">Cancellation fee {money(item.cancellation_fee)}</p>}
        </div>
      </div>
      <div className="mt-2 flex flex-wrap gap-3 text-sm">
        {terms.can_change_dates && (
          <button className="text-blue-600" onClick={() => setEditing(editing ? null : { check_in: item.check_in, check_out: item.check_out, guests: item.guests, rooms: item.rooms })}>
            Change dates or guests
          </button>
        )}
        {terms.can_cancel && <button className="text-red-700" onClick={cancel}>Cancel booking</button>}
      </div>
      {editing && (
        <div className="mt-3 grid gap-3 rounded border bg-gray-50 p-3 text-sm sm:grid-cols-4">
          <label>Check-in<input className={inputClass} type="date" value={editing.check_in} onChange={(e) => setEditing({ ...editing, check_in: e.target.value })} /></label>
          <label>Check-out<input className={inputClass} type="date" value={editing.check_out} onChange={(e) => setEditing({ ...editing, check_out: e.target.value })} /></label>
          <label>Guests<input className={inputClass} type="number" min="1" max="20" value={editing.guests} onChange={(e) => setEditing({ ...editing, guests: e.target.value })} /></label>
          <label>Rooms<input className={inputClass} type="number" min="1" max="10" value={editing.rooms} onChange={(e) => setEditing({ ...editing, rooms: e.target.value })} /></label>
          <div className="flex gap-2 sm:col-span-4">
            <button className="rounded bg-blue-600 px-3 py-1.5 font-semibold text-white" onClick={saveDates}>Save new dates</button>
            <button className="rounded border px-3 py-1.5" onClick={() => setEditing(null)}>Keep current dates</button>
          </div>
        </div>
      )}
    </li>
  )
}

// R10: shortlisted stays with a full price breakdown, side-by-side comparison of
// 2 to 4 stays, and booking with the stay's cancellation and payment deadlines.
export default function StayShortlist() {
  const [trips, setTrips] = useState([])
  const [tripId, setTripId] = useState('')
  const [items, setItems] = useState(null)
  const [selected, setSelected] = useState([])
  const [editing, setEditing] = useState(null)
  const [booking, setBooking] = useState(null)
  const [comparison, setComparison] = useState(null)
  const [compareForm, setCompareForm] = useState(null)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const [reload, setReload] = useState(0)
  const [booked, setBooked] = useState([])

  useEffect(() => {
    api.get('/stay-bookings').then((res) => setBooked(res.data)).catch(() => setBooked([]))
  }, [reload])

  useEffect(() => {
    api.get('/trips').then((res) => setTrips(res.data)).catch(() => setTrips([]))
  }, [])

  useEffect(() => {
    let ignore = false
    api
      .get('/stay-shortlist', { params: tripId ? { budget_id: tripId } : {} })
      .then((res) => {
        if (ignore) return
        setItems(res.data)
        setSelected((ids) => ids.filter((id) => res.data.some((item) => item.id === id)))
      })
      .catch((err) => {
        if (!ignore) setError(errorMessage(err))
      })
    return () => {
      ignore = true
    }
  }, [tripId, reload])

  function toggle(item) {
    setComparison(null)
    setSelected((ids) => {
      if (ids.includes(item.id)) return ids.filter((id) => id !== item.id)
      if (ids.length >= MAX_COMPARE) {
        setError(`You can compare up to ${MAX_COMPARE} stays at a time.`)
        return ids
      }
      return [...ids, item.id]
    })
  }

  const chosen = (items ?? []).filter((item) => selected.includes(item.id))

  async function compare(base) {
    setCompareForm(base)
    setError('')
    try {
      const res = await api.get('/stay-compare', {
        params: { ids: [...new Set(chosen.map((item) => item.accommodation_id))], ...base },
      })
      setComparison(res.data)
    } catch (err) {
      setComparison(null)
      setError(errorMessage(err))
    }
  }

  async function saveDates(item) {
    setError('')
    try {
      await api.put(`/stay-shortlist/${item.id}`, {
        check_in: editing.check_in, check_out: editing.check_out, guests: Number(editing.guests), rooms: Number(editing.rooms), note: editing.note || null,
      })
      setEditing(null)
      setComparison(null)
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  async function remove(item) {
    try {
      await api.delete(`/stay-shortlist/${item.id}`)
      setComparison(null)
      setReload((n) => n + 1)
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  function onBooked(saved) {
    setBooking(null)
    setReload((n) => n + 1)
    setNotice(`Booked ${saved.title}. It is in My bookings, and you will be reminded before the cancellation and payment deadlines.`)
  }

  const uniqueStays = new Set(chosen.map((item) => item.accommodation_id)).size

  return (
    <div className="mx-auto max-w-6xl p-6">
      <TravelTabs />
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-3xl font-bold">Compare and manage stays</h1>
          <p className="text-gray-600">See the full price with taxes and fees, compare up to {MAX_COMPARE} stays side by side, then book.</p>
        </div>
        <label className="text-sm">
          Shortlist
          <select className={inputClass} value={tripId} onChange={(e) => { setTripId(e.target.value); setSelected([]); setComparison(null) }}>
            <option value="">My shortlist</option>
            {trips.map((t) => <option key={t.id} value={t.id}>Trip: {t.title}</option>)}
          </select>
        </label>
      </div>

      <FloatingNotice notice={notice} error={error} setNotice={setNotice} setError={setError} />

      {items?.length === 0 && (
        <p className="mt-6 rounded-lg bg-white p-6 text-center text-gray-600 shadow">
          Nothing shortlisted yet. Use ☆ Shortlist on <Link className="text-blue-600" to="/stays">Stays</Link>.
        </p>
      )}

      {items?.length > 0 && (
        <div className="mt-6 flex flex-wrap items-center gap-3 rounded-lg bg-white p-3 text-sm shadow">
          <span className="text-gray-600">Selected {chosen.length} of {MAX_COMPARE}</span>
          <button
            className="rounded bg-blue-600 px-3 py-1.5 font-semibold text-white disabled:opacity-50"
            disabled={uniqueStays < 2}
            onClick={() => compare({ check_in: chosen[0].check_in, check_out: chosen[0].check_out, guests: chosen[0].guests, rooms: chosen[0].rooms })}
          >
            Compare selected
          </button>
          {uniqueStays < 2 && <span className="text-gray-500">Tick 2 to {MAX_COMPARE} different stays to compare them.</span>}
        </div>
      )}

      {comparison && compareForm && (
        <section className="mt-6 rounded-lg bg-white p-4 shadow">
          <form onSubmit={(e) => { e.preventDefault(); compare(compareForm) }} className="flex flex-wrap items-end gap-3 text-sm">
            <h2 className="mr-auto text-xl font-semibold">Side by side</h2>
            <label>Check-in<input className={inputClass} type="date" value={compareForm.check_in} onChange={(e) => setCompareForm({ ...compareForm, check_in: e.target.value })} /></label>
            <label>Check-out<input className={inputClass} type="date" value={compareForm.check_out} onChange={(e) => setCompareForm({ ...compareForm, check_out: e.target.value })} /></label>
            <label>Guests<input className={`${inputClass} w-20`} type="number" min="1" max="20" value={compareForm.guests} onChange={(e) => setCompareForm({ ...compareForm, guests: e.target.value })} /></label>
            <label>Rooms<input className={`${inputClass} w-20`} type="number" min="1" max="10" value={compareForm.rooms} onChange={(e) => setCompareForm({ ...compareForm, rooms: e.target.value })} /></label>
            <button className="rounded border px-3 py-2">Update</button>
          </form>

          <div className="mt-4 overflow-x-auto">
            <table className="w-full min-w-[640px] text-sm">
              <thead>
                <tr className="text-left align-bottom">
                  <th className="w-44 p-2" />
                  {comparison.stays.map((s) => (
                    <th key={s.id} className="p-2">
                      <div className="flex flex-wrap gap-1">
                        {Object.entries(comparison.highlights).filter(([, id]) => id === s.id).map(([key]) => (
                          <span key={key} className="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">{HIGHLIGHTS[key]}</span>
                        ))}
                      </div>
                      <p className="mt-1 font-semibold">{s.name}</p>
                      <p className="text-xs font-normal text-gray-500">{s.property_type} · {s.destination?.name}</p>
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y">
                {[
                  ['Total price', (s) => <span className="text-base font-bold">{money(s.quote.total)}</span>],
                  ['Rooms', (s) => `${roomsText(s.quote)}${s.quote.rooms_needed > 1 ? ` (${s.quote.rooms_needed} needed for ${s.quote.guests} guests)` : ''}`],
                  ['Room cost', (s) => money(s.quote.room_cost)],
                  ['Cleaning fee', (s) => money(s.quote.cleaning_fee)],
                  ['Taxes', (s) => `${money(s.quote.taxes)} (${s.quote.tax_percent}%)`],
                  ['Per night', (s) => money(s.quote.average_per_night)],
                  ['Per person', (s) => money(s.quote.per_person)],
                  ['Rating', (s) => `★ ${s.rating} (${s.review_count} reviews)`],
                  ['From centre', (s) => (s.distance_km === null ? '—' : `${s.distance_km} km`)],
                  ['Cancellation', (s) => <span className={cancellationTone(s.quote)}>{cancellationText(s.quote)}</span>],
                  ['Payment', (s) => paymentText(s.quote)],
                  ['Check-in / out', (s) => `from ${clock(s.quote.check_in_at)} · by ${clock(s.quote.check_out_at)}`],
                ].map(([rowLabel, cell]) => (
                  <tr key={rowLabel}>
                    <th className="p-2 text-left font-medium text-gray-600">{rowLabel}</th>
                    {comparison.stays.map((s) => <td key={s.id} className="p-2">{cell(s)}</td>)}
                  </tr>
                ))}
                {comparison.amenities.map((a) => (
                  <tr key={a.amenity}>
                    <th className="p-2 text-left font-normal text-gray-600">{label(a.amenity)}</th>
                    {comparison.stays.map((s) => (
                      <td key={s.id} className="p-2">{a.stays[s.id] ? <span className="text-green-700">✓</span> : <span className="text-gray-300">—</span>}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="mt-2 text-xs text-gray-500">
            Prices are for {day(comparison.check_in)} to {day(comparison.check_out)}, {comparison.guests} guests. Stay listings and policies are demo data.
          </p>
        </section>
      )}

      <ul className="mt-6 space-y-3">
        {items?.map((item) => (
          <li key={item.id} className={`rounded-lg bg-white p-4 shadow ${selected.includes(item.id) ? 'ring-2 ring-blue-500' : ''}`}>
            <div className="flex flex-wrap items-start justify-between gap-4">
              <label className="flex items-start gap-3">
                <input type="checkbox" className="mt-1.5" checked={selected.includes(item.id)} onChange={() => toggle(item)} disabled={item.dates_passed} />
                <span>
                  <span className="font-semibold">{item.accommodation.name}</span>
                  <span className="ml-2 rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{item.accommodation.property_type}</span>
                  <span className="block text-sm text-gray-600">
                    {item.accommodation.destination?.name} · ★ {item.accommodation.rating} · {day(item.check_in)} to {day(item.check_out)} · {item.guests} guests
                  </span>
                  <span className="block text-xs text-gray-500">
                    {item.budget ? `Trip: ${item.budget.title} · ` : ''}added by {item.user?.name}{item.note ? ` · “${item.note}”` : ''}
                  </span>
                </span>
              </label>

              {item.quote ? (
                <div className="w-full max-w-xs">
                  <Breakdown quote={item.quote} />
                  <p className={`mt-1 text-xs ${cancellationTone(item.quote)}`}>{cancellationText(item.quote)}</p>
                  <p className="text-xs text-gray-500">{paymentText(item.quote)}</p>
                </div>
              ) : (
                <p className="text-sm text-red-700">These dates have passed. Change the dates to see prices.</p>
              )}
            </div>

            <div className="mt-3 flex flex-wrap gap-3 text-sm">
              {item.quote && (
                <button
                  className="rounded bg-blue-600 px-3 py-1 font-semibold text-white disabled:opacity-50"
                  disabled={!item.quote.available}
                  onClick={() => setBooking(booking === item.id ? null : item.id)}
                >
                  Book
                </button>
              )}
              {item.can_edit && (
                <>
                  <button className="text-blue-600" onClick={() => setEditing(editing?.id === item.id ? null : { id: item.id, check_in: item.check_in, check_out: item.check_out, guests: item.guests, rooms: item.rooms, note: item.note ?? '' })}>
                    Change dates or guests
                  </button>
                  <button className="text-red-700" onClick={() => remove(item)}>Remove</button>
                </>
              )}
            </div>

            {editing?.id === item.id && (
              <div className="mt-3 grid gap-3 rounded border bg-gray-50 p-3 text-sm sm:grid-cols-5">
                <label>Check-in<input className={inputClass} type="date" value={editing.check_in} onChange={(e) => setEditing({ ...editing, check_in: e.target.value })} /></label>
                <label>Check-out<input className={inputClass} type="date" value={editing.check_out} onChange={(e) => setEditing({ ...editing, check_out: e.target.value })} /></label>
                <label>Guests<input className={inputClass} type="number" min="1" max="20" value={editing.guests} onChange={(e) => setEditing({ ...editing, guests: e.target.value })} /></label>
                <label>Rooms<input className={inputClass} type="number" min="1" max="10" value={editing.rooms} onChange={(e) => setEditing({ ...editing, rooms: e.target.value })} /></label>
                <label>Note<input className={inputClass} value={editing.note} maxLength={500} onChange={(e) => setEditing({ ...editing, note: e.target.value })} /></label>
                <div className="flex gap-2 sm:col-span-5">
                  <button className="rounded bg-blue-600 px-3 py-1.5 font-semibold text-white" onClick={() => saveDates(item)}>Save</button>
                  <button className="rounded border px-3 py-1.5" onClick={() => setEditing(null)}>Cancel</button>
                </div>
              </div>
            )}

            {booking === item.id && item.quote && <BookForm item={item} trips={trips} onBooked={onBooked} onCancel={() => setBooking(null)} />}
          </li>
        ))}
      </ul>

      {booked.length > 0 && (
        <section className="mt-10">
          <h2 className="text-2xl font-semibold">Booked stays</h2>
          <p className="text-sm text-gray-600">Cancel for free until the deadline; after it the first night is charged, and non-refundable stays cost the full price. Dates can change while free cancellation is open.</p>
          <ul className="mt-3 space-y-3">
            {booked.map((item) => (
              <BookedStay key={item.id} item={item} onChanged={() => setReload((n) => n + 1)} setNotice={setNotice} setError={setError} />
            ))}
          </ul>
        </section>
      )}

      <p className="mt-10 text-sm text-gray-500">
        Are you a travel agent? <Link className="text-blue-600" to="/agent/listings">List your stays →</Link>
      </p>
    </div>
  )
}
