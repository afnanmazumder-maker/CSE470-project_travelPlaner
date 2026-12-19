import { useEffect, useMemo, useRef, useState } from 'react'
import api, { errorMessage } from '../api'
import { useAuth } from '../AuthContext'
import Avatar from '../components/Avatar'

const inputClass = 'mt-1 w-full rounded border px-3 py-2'
const MAX_PHOTO_BYTES = 2 * 1024 * 1024

export default function Profile() {
  const { user, updateUser } = useAuth()
  const fileInput = useRef(null)

  const [name, setName] = useState(user.name)
  const [photo, setPhoto] = useState(null) // newly chosen file
  const [removePhoto, setRemovePhoto] = useState(false)
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const [passwords, setPasswords] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [changing, setChanging] = useState(false)
  const [passwordMessage, setPasswordMessage] = useState('')
  const [passwordError, setPasswordError] = useState('')

  // A temporary URL to preview the chosen file; freed when it is replaced or the page closes.
  const preview = useMemo(() => (photo ? URL.createObjectURL(photo) : null), [photo])
  useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview])

  function choosePhoto(e) {
    const file = e.target.files[0]
    if (!file) return

    if (!file.type.startsWith('image/')) {
      setError('Choose an image file (JPG, PNG or WebP).')
    } else if (file.size > MAX_PHOTO_BYTES) {
      setError('The photo must be 2 MB or smaller.')
    } else {
      setError('')
      setPhoto(file)
      setRemovePhoto(false)
    }
    e.target.value = ''
  }

  function dropPhoto() {
    setPhoto(null)
    setRemovePhoto(true)
  }

  async function saveProfile(e) {
    e.preventDefault()
    setSaving(true)
    setError('')
    setMessage('')

    const body = new FormData()
    body.append('name', name)
    if (photo) body.append('avatar', photo)
    if (removePhoto) body.append('remove_avatar', '1')

    try {
      const res = await api.post('/account', body)
      updateUser(res.data)
      setPhoto(null)
      setRemovePhoto(false)
      setMessage('Profile saved.')
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setSaving(false)
    }
  }

  async function changePassword(e) {
    e.preventDefault()
    setChanging(true)
    setPasswordError('')
    setPasswordMessage('')

    try {
      await api.put('/account/password', passwords)
      setPasswords({ current_password: '', password: '', password_confirmation: '' })
      setPasswordMessage('Password changed.')
    } catch (err) {
      setPasswordError(errorMessage(err))
    } finally {
      setChanging(false)
    }
  }

  const shown = removePhoto ? { name } : preview ? { name, avatar_url: preview } : { ...user, name }
  const hasPhoto = Boolean(preview || (user.avatar_url && !removePhoto))

  return (
    <div className="mx-auto max-w-2xl p-6">
      <h1 className="text-3xl font-bold">Profile</h1>

      <form onSubmit={saveProfile} className="mt-6 space-y-4 rounded-xl bg-white p-5 shadow">
        <div className="flex items-center gap-4">
          <Avatar user={shown} size={80} />
          <div className="flex flex-wrap gap-2">
            <input ref={fileInput} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={choosePhoto} />
            <button type="button" className="rounded border px-3 py-1.5 text-sm hover:bg-gray-100" onClick={() => fileInput.current.click()}>
              {hasPhoto ? 'Change photo' : 'Add photo'}
            </button>
            {hasPhoto && (
              <button type="button" className="rounded border px-3 py-1.5 text-sm hover:bg-gray-100" onClick={dropPhoto}>Remove photo</button>
            )}
            <p className="w-full text-xs text-gray-500">JPG, PNG or WebP, up to 2 MB.</p>
          </div>
        </div>

        <label className="block text-sm">
          Name
          <input className={inputClass} value={name} onChange={(e) => setName(e.target.value)} maxLength={255} required />
        </label>

        <label className="block text-sm">
          Email
          <input className={`${inputClass} cursor-not-allowed bg-gray-100 text-gray-600`} value={user.email} disabled readOnly />
          <span className="mt-1 block text-xs text-gray-500">Your email is locked and cannot be changed.</span>
        </label>

        {error && <p className="rounded bg-red-50 p-2 text-red-700">{error}</p>}
        {message && <p className="rounded bg-green-50 p-2 text-green-800">{message}</p>}

        <button className="rounded bg-blue-600 px-4 py-2 font-semibold text-white disabled:opacity-60" disabled={saving}>
          {saving ? 'Saving...' : 'Save changes'}
        </button>
      </form>

      <form onSubmit={changePassword} className="mt-6 space-y-4 rounded-xl bg-white p-5 shadow">
        <h2 className="text-xl font-semibold">Change password</h2>

        {[
          ['current_password', 'Current password', 'current-password'],
          ['password', 'New password (at least 8 characters)', 'new-password'],
          ['password_confirmation', 'Confirm new password', 'new-password'],
        ].map(([field, label, autoComplete]) => (
          <label key={field} className="block text-sm">
            {label}
            <input
              className={inputClass}
              type="password"
              autoComplete={autoComplete}
              value={passwords[field]}
              onChange={(e) => setPasswords({ ...passwords, [field]: e.target.value })}
              required
            />
          </label>
        ))}

        {passwordError && <p className="rounded bg-red-50 p-2 text-red-700">{passwordError}</p>}
        {passwordMessage && <p className="rounded bg-green-50 p-2 text-green-800">{passwordMessage}</p>}

        <button className="rounded border px-4 py-2 font-semibold hover:bg-gray-100 disabled:opacity-60" disabled={changing}>
          {changing ? 'Changing...' : 'Change password'}
        </button>
      </form>
    </div>
  )
}
