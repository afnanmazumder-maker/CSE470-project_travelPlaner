import { Navigate, Route, Routes } from 'react-router-dom'
import Layout from './components/Layout'
import ProtectedRoute from './components/ProtectedRoute'
import AgentListings from './pages/AgentListings'
import Bookings from './pages/Bookings'
import BudgetDashboard from './pages/BudgetDashboard'
import Budgets from './pages/Budgets'
import Destination from './pages/Destination'
import Explore from './pages/Explore'
import FlightAdmin from './pages/FlightAdmin'
import FlightSearch from './pages/FlightSearch'
import GroupTrips from './pages/GroupTrips'
import ItineraryBoard from './pages/ItineraryBoard'
import JoinTrip from './pages/JoinTrip'
import Landing from './pages/Landing'
import LanguageHelper from './pages/LanguageHelper'
import Login from './pages/Login'
import MyTrips from './pages/MyTrips'
import NotificationSettings from './pages/NotificationSettings'
import Notifications from './pages/Notifications'
import Onboarding from './pages/Onboarding'
import Preferences from './pages/Preferences'
import Profile from './pages/Profile'
import Recommendations from './pages/Recommendations'
import Register from './pages/Register'
import SpendTracker from './pages/SpendTracker'
import StaySearch from './pages/StaySearch'
import StayShortlist from './pages/StayShortlist'
import Timeline from './pages/Timeline'
import TripForm from './pages/TripForm'
import TripItinerary from './pages/TripItinerary'
import TripMapPage from './pages/TripMapPage'
import VarianceReport from './pages/VarianceReport'
import VisaAdmin from './pages/VisaAdmin'
import VisaChecker from './pages/VisaChecker'

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />
      <Route
        path="/welcome"
        element={
          <ProtectedRoute allowIncomplete>
            <Onboarding />
          </ProtectedRoute>
        }
      />

      <Route element={<Layout />}>
        <Route path="/" element={<Landing />} />
        <Route path="/explore" element={<Explore />} />
        <Route path="/destinations/:id" element={<Destination />} />
        <Route path="/phrasebook" element={<LanguageHelper />} />
        <Route path="/join/:token" element={<JoinTrip />} />
        <Route
          path="/trips"
          element={
            <ProtectedRoute>
              <GroupTrips />
            </ProtectedRoute>
          }
        />
        <Route
          path="/trips/:id"
          element={
            <ProtectedRoute>
              <ItineraryBoard />
            </ProtectedRoute>
          }
        />
        <Route
          path="/profile"
          element={
            <ProtectedRoute>
              <Profile />
            </ProtectedRoute>
          }
        />
        <Route
          path="/my-trips"
          element={
            <ProtectedRoute>
              <MyTrips />
            </ProtectedRoute>
          }
        />
        <Route
          path="/my-trips/new"
          element={
            <ProtectedRoute>
              <TripForm />
            </ProtectedRoute>
          }
        />
        <Route
          path="/my-trips/:id/edit"
          element={
            <ProtectedRoute>
              <TripForm />
            </ProtectedRoute>
          }
        />
        <Route
          path="/my-trips/:id/itinerary"
          element={
            <ProtectedRoute>
              <TripItinerary />
            </ProtectedRoute>
          }
        />
        <Route
          path="/my-trips/:id/map"
          element={
            <ProtectedRoute>
              <TripMapPage />
            </ProtectedRoute>
          }
        />
        <Route
          path="/recommendations"
          element={
            <ProtectedRoute>
              <Recommendations />
            </ProtectedRoute>
          }
        />
        <Route
          path="/preferences"
          element={
            <ProtectedRoute>
              <Preferences />
            </ProtectedRoute>
          }
        />
        <Route
          path="/budgets"
          element={
            <ProtectedRoute>
              <Budgets />
            </ProtectedRoute>
          }
        />
        <Route
          path="/budgets/:id"
          element={
            <ProtectedRoute>
              <BudgetDashboard />
            </ProtectedRoute>
          }
        />
        <Route
          path="/flights"
          element={
            <ProtectedRoute>
              <FlightSearch />
            </ProtectedRoute>
          }
        />
        <Route
          path="/stays"
          element={
            <ProtectedRoute>
              <StaySearch />
            </ProtectedRoute>
          }
        />
        <Route
          path="/bookings"
          element={
            <ProtectedRoute>
              <Bookings />
            </ProtectedRoute>
          }
        />
        <Route
          path="/admin/flights"
          element={
            <ProtectedRoute>
              <FlightAdmin />
            </ProtectedRoute>
          }
        />
        <Route
          path="/budgets/:id/spending"
          element={
            <ProtectedRoute>
              <SpendTracker />
            </ProtectedRoute>
          }
        />
        <Route
          path="/budgets/:id/report"
          element={
            <ProtectedRoute>
              <VarianceReport />
            </ProtectedRoute>
          }
        />
        <Route path="/visa" element={<VisaChecker />} />
        <Route
          path="/admin/visa"
          element={
            <ProtectedRoute>
              <VisaAdmin />
            </ProtectedRoute>
          }
        />
        <Route
          path="/notifications"
          element={
            <ProtectedRoute>
              <Notifications />
            </ProtectedRoute>
          }
        />
        <Route
          path="/notifications/settings"
          element={
            <ProtectedRoute>
              <NotificationSettings />
            </ProtectedRoute>
          }
        />
        <Route
          path="/timeline"
          element={
            <ProtectedRoute>
              <Timeline />
            </ProtectedRoute>
          }
        />
        <Route
          path="/stays/shortlist"
          element={
            <ProtectedRoute>
              <StayShortlist />
            </ProtectedRoute>
          }
        />
        <Route
          path="/agent/listings"
          element={
            <ProtectedRoute>
              <AgentListings />
            </ProtectedRoute>
          }
        />
      </Route>

      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}