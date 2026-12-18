import { Navigate, Outlet } from 'react-router-dom'
import { useAuth } from '../AuthContext'
import SiteHeader from './SiteHeader'

export default function Layout() {
  const { user, loading, onboarded } = useAuth()

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center" role="status" aria-label="Loading">
        <div className="h-10 w-10 animate-spin rounded-full border-4 border-blue-100 border-t-blue-600" />
      </div>
    )
  }

  if (user && !onboarded) {
    return <Navigate to="/welcome" replace />
  }

  return (
    <div className="min-h-screen">
      <SiteHeader />
      <main>
        <Outlet />
      </main>
    </div>
  )
}