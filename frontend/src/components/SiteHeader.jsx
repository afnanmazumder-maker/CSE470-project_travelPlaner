import { useEffect, useState } from 'react'
import { Link, NavLink, useLocation } from 'react-router-dom'
import { useAuth } from '../AuthContext'
import NotificationBell from './NotificationBell'
import { TravelNavLink } from './TravelTabs'

const linkClass = ({ isActive }) =>
  `rounded-full px-3 py-1.5 font-medium ${isActive ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-100 hover:text-blue-700'}`

export default function SiteHeader() {
  const { user, logout } = useAuth()
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  const [scrolled, setScrolled] = useState(false)

  useEffect(() => setOpen(false), [pathname])

  // Only flips state when crossing the threshold, so scrolling does not re-render.
  useEffect(() => {
    const onScroll = () => setScrolled((prev) => (prev !== window.scrollY > 8 ? !prev : prev))
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])

  return (
    <header className={`glass sticky top-0 z-[1000] border-b transition-shadow ${scrolled ? 'border-gray-200 shadow-sm' : 'border-transparent'}`}>
      <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-2.5">
        <Link to="/" className="flex items-center">
          <span className="font-display text-xl font-bold text-blue-800">Voyenta</span>
        </Link>

        <button
          className="rounded-full border px-3 py-1.5 text-sm lg:hidden"
          aria-expanded={open}
          aria-controls="main-nav"
          onClick={() => setOpen((o) => !o)}
        >
          {open ? 'Close' : 'Menu'}
        </button>

        <nav
          id="main-nav"
          className={`${open ? 'flex' : 'hidden'} absolute inset-x-0 top-full flex-col items-stretch gap-1 border-b bg-white p-3 text-sm shadow-lg lg:static lg:flex lg:flex-row lg:flex-wrap lg:items-center lg:gap-1 lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none`}
        >
          <NavLink to="/explore" className={linkClass}>Explore</NavLink>
          <NavLink to="/phrasebook" className={linkClass}>Phrasebook</NavLink>
          <NavLink to="/visa" className={linkClass}>Visa</NavLink>

          {user ? (
            <>
              <NavLink to="/recommendations" className={linkClass}>For you</NavLink>
              <NavLink to="/preferences" className={linkClass}>Interests</NavLink>
              <NavLink to="/budgets" className={linkClass}>Budgets</NavLink>
              <NavLink to="/trips" className={linkClass}>Group trips</NavLink>
              <TravelNavLink className={linkClass} />
              <NotificationBell className={linkClass} />
              <span className="px-2 text-gray-500">{user.name}</span>
              <button className="rounded-full border px-4 py-1.5 font-medium hover:bg-gray-100" onClick={logout}>Log out</button>
            </>
          ) : (
            <>
              <Link className="rounded-full px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-100 hover:text-blue-700" to="/login">Log in</Link>
              <Link className="rounded-full bg-blue-600 px-4 py-1.5 text-center font-semibold text-white shadow" to="/register">
                Sign up
              </Link>
            </>
          )}
        </nav>
      </div>
    </header>
  )
}
