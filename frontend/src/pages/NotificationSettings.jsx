import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { errorMessage } from '../api'
import FloatingNotice from '../components/FloatingNotice'
import { TYPE_ICONS } from '../notificationFormat'

const inputClass = 'mt-1 w-full rounded border px-3 py-2'

// R18: which reminders to get, by in-app and email, plus the daily digest and lead times.
export default function NotificationSettings() {
  const [form, setForm] = useState(null)
  const [saving, setSaving] = useState(false)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    api.get('/notification-settings').then((res) => setForm(res.data)).catch((err) => setError(errorMessage(err)))
  }, [])

  if (!form) {
    return <p className="p-6 text-gray-600">{error || 'Loading...'}</p>
  }

  const set = (name, value) => setForm({ ...form, [name]: value })

  function toggleType(type, channel) {
    setForm({
      ...form,
      types: form.types.map((t) => (t.type === type ? { ...t, [channel]: !t[channel] } : t)),
    })
  }

  async function save(e) {
    e.preventDefault()
    setSaving(true)
    setError('')
    try {
      const types = Object.fromEntries(form.types.map((t) => [t.type, { in_app: t.in_app, email: t.email }]))
      const res = await api.put('/notification-settings', {
        email_enabled: form.email_enabled,
        in_app_enabled: form.in_app_enabled,
        daily_digest: form.daily_digest,
        digest_time: form.digest_time,
        checkin_lead_hours: Number(form.checkin_lead_hours),
        deadline_lead_days: Number(form.deadline_lead_days),
        types,
      })
      setForm(res.data)
      setNotice('Settings saved.')
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="mx-auto max-w-3xl p-6">
      <Link className="text-blue-600" to="/notifications">&larr; Notifications</Link>
      <h1 className="mt-2 text-3xl font-bold">Notification settings</h1>
      <p className="text-gray-600">Choose which reminders you get and how far ahead.</p>

      <FloatingNotice notice={notice} error={error} setNotice={setNotice} setError={setError} />

      <form onSubmit={save} className="mt-6 space-y-6">
        <section className="rounded-lg bg-white p-4 shadow">
          <h2 className="text-lg font-semibold">Channels</h2>
          <label className="mt-3 flex items-center gap-2">
            <input type="checkbox" checked={form.in_app_enabled} onChange={(e) => set('in_app_enabled', e.target.checked)} />
            Show reminders in the Voyenta inbox (🔔)
          </label>
          <label className="mt-2 flex items-center gap-2">
            <input type="checkbox" checked={form.email_enabled} onChange={(e) => set('email_enabled', e.target.checked)} />
            Email me a copy
          </label>
        </section>

        <section className="overflow-x-auto rounded-lg bg-white shadow">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 text-left text-xs uppercase text-gray-500">
              <tr>
                <th className="p-3">Reminder</th>
                <th className="p-3 text-center">In app</th>
                <th className="p-3 text-center">Email</th>
              </tr>
            </thead>
            <tbody className="divide-y">
              {form.types.map((t) => (
                <tr key={t.type}>
                  <td className="p-3">
                    <span aria-hidden="true">{TYPE_ICONS[t.type]} </span>
                    {t.label}
                  </td>
                  <td className="p-3 text-center">
                    <input
                      type="checkbox"
                      aria-label={`${t.label} in app`}
                      checked={t.in_app}
                      disabled={!form.in_app_enabled}
                      onChange={() => toggleType(t.type, 'in_app')}
                    />
                  </td>
                  <td className="p-3 text-center">
                    {t.email_available ? (
                      <input
                        type="checkbox"
                        aria-label={`${t.label} by email`}
                        checked={t.email}
                        disabled={!form.email_enabled}
                        onChange={() => toggleType(t.type, 'email')}
                      />
                    ) : (
                      <span className="text-xs text-gray-400" title="Flight alerts already email you">sent by Flights</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className="grid gap-4 rounded-lg bg-white p-4 shadow sm:grid-cols-2">
          <label className="text-sm">
            Check-in reminder (hours before departure)
            <input className={inputClass} type="number" min="1" max="72" value={form.checkin_lead_hours}
              onChange={(e) => set('checkin_lead_hours', e.target.value)} />
          </label>
          <label className="text-sm">
            Payment and cancellation reminders (days before)
            <input className={inputClass} type="number" min="1" max="14" value={form.deadline_lead_days}
              onChange={(e) => set('deadline_lead_days', e.target.value)} />
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={form.daily_digest} onChange={(e) => set('daily_digest', e.target.checked)} />
            Daily digest on travel days
          </label>
          <label className="text-sm">
            Digest time ({form.timezone})
            <input className={inputClass} type="time" value={form.digest_time} disabled={!form.daily_digest}
              onChange={(e) => set('digest_time', e.target.value)} />
          </label>
        </section>

        <button className="rounded bg-blue-600 px-4 py-2 font-semibold text-white" disabled={saving}>
          {saving ? 'Saving...' : 'Save settings'}
        </button>
      </form>
    </div>
  )
}
