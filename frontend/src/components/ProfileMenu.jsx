import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '../AuthContext'
import Avatar from './Avatar'

const itemClass = 'block w-full rounded-lg px-3 py-2 text-left text-sm text-gray-800 hover:bg-gray-100'

// The name in the top bar opens this menu: profile, recommendations, interests and log out.
export default function ProfileMenu() {
  const { user, logout } = useAuth()
  const [open, setOpen] = useState(false)
  const ref = useRef(null)
  const close = () => setOpen(false)

  useEffect(() => {
    if (!open) return

    function onPointerDown(e) {
      if (!ref.current?.contains(e.target)) setOpen(false)
    }
    function onKey(e) {
      if (e.key === 'Escape') setOpen(false)
    }

    document.addEventListener('pointerdown', onPointerDown)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('pointerdown', onPointerDown)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  return (
    <div ref={ref} className="relative">
      <button
        className="flex items-center gap-2 rounded-full border py-1 pl-1 pr-3 hover:bg-gray-100"
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => setOpen((o) => !o)}
      >
        <Avatar user={user} size={28} />
        <span className="max-w-32 truncate font-medium">{user.name}</span>
        <span aria-hidden="true" className="text-xs text-gray-500">▾</span>
      </button>

      {open && (
        <div role="menu" className="absolute right-0 top-full z-[1100] mt-2 w-56 rounded-xl border bg-white p-1.5 shadow-lg">
          <div className="border-b px-3 pb-2 pt-1">
            <p className="truncate text-sm font-semibold">{user.name}</p>
            <p className="truncate text-xs text-gray-500">{user.email}</p>
          </div>
          <div className="mt-1.5 space-y-0.5">
            <Link role="menuitem" className={itemClass} to="/profile" onClick={close}>Profile</Link>
            <Link role="menuitem" className={itemClass} to="/recommendations" onClick={close}>For you</Link>
            <Link role="menuitem" className={itemClass} to="/preferences" onClick={close}>Interests</Link>
            <button role="menuitem" className={`${itemClass} text-red-700 hover:bg-red-50`} onClick={logout}>Log out</button>
          </div>
        </div>
      )}
    </div>
  )
}
