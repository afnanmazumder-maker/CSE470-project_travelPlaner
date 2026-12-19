import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import api from '../api'
import { useAuth } from '../AuthContext'
import DestinationCard from '../components/DestinationCard'
import InteractiveLogo from '../components/InteractiveLogo'
import Reveal from '../components/Reveal'

// To add a feature to the landing page, add an entry here.
// needsLogin: true shows a lock to logged-out visitors. soon: true shows "Coming soon".
const FEATURES = [
  { title: 'Explore destinations', blurb: 'Search cities and filter by budget, climate, themes and season.', to: '/explore', needsLogin: false },
  { title: 'Recommended for you', blurb: 'Places matched to your interests, with a reason for each.', to: '/recommendations', needsLogin: true },
  { title: 'Your interests', blurb: 'Tell us what you love so suggestions fit you.', to: '/preferences', needsLogin: true },
  { title: 'Trips and itineraries', blurb: 'Plan trips with several stops and get a day-by-day itinerary built from nearby attractions.', to: '/my-trips', needsLogin: true },
  { title: 'Reviews and journal', blurb: 'Record your trips and rate the places you visited.', soon: true },
]

function FeatureCard({ feature, loggedIn }) {
  const base = 'block rounded-xl bg-white p-5 shadow transition-transform duration-300'

  if (feature.soon) {
    return (
      <div className={`${base} opacity-70`}>
        <h3 className="font-semibold">{feature.title}</h3>
        <p className="mt-1 text-sm text-gray-600">{feature.blurb}</p>
        <p className="mt-2 text-xs font-medium text-gray-500">Coming soon</p>
      </div>
    )
  }

  const locked = feature.needsLogin && !loggedIn

  return (
    <Link to={locked ? '/login' : feature.to} className={`${base} hover:-translate-y-1 hover:shadow-lg`}>
      <h3 className="font-semibold">{feature.title}</h3>
      <p className="mt-1 text-sm text-gray-600">{feature.blurb}</p>
      <p className={`mt-2 text-xs font-medium ${locked ? 'text-amber-700' : 'text-blue-700'}`}>
        {locked ? '🔒 Log in to use' : 'Open'}
      </p>
    </Link>
  )
}

export default function Landing() {
  const { user } = useAuth()
  const navigate = useNavigate()
  const [query, setQuery] = useState('')
  const [featured, setFeatured] = useState([])
  const [needsInterests, setNeedsInterests] = useState(false)

  useEffect(() => {
    let ignore = false

    api
      .get('/destinations', { params: { per_page: 6 } })
      .then((res) => {
        if (!ignore) setFeatured(res.data.data)
      })
      .catch(() => {})

    return () => {
      ignore = true
    }
  }, [])

  useEffect(() => {
    if (!user) {
      setNeedsInterests(false)
      return
    }

    let ignore = false

    api
      .get('/preferences')
      .then((res) => {
        if (!ignore) setNeedsInterests(Object.keys(res.data.interest_weights).length === 0)
      })
      .catch(() => {})

    return () => {
      ignore = true
    }
  }, [user])

  function handleSearch(e) {
    e.preventDefault()
    const term = query.trim()
    navigate(term ? `/explore?q=${encodeURIComponent(term)}` : '/explore')
  }

  return (
    <div>
      <section className="hero-bg relative overflow-hidden px-4 pb-20 pt-10 text-white">
        <div className="blob -left-24 -top-24 h-96 w-96 bg-blue-400" aria-hidden="true" />
        <div className="blob -bottom-32 right-0 h-96 w-96 bg-coral" style={{ animationDelay: '-6s', opacity: 0.25 }} aria-hidden="true" />

        <div className="relative mx-auto max-w-4xl text-center">
          <InteractiveLogo className="mx-auto h-56 w-full max-w-4xl sm:h-80" />
          <h1 className="mt-4 text-4xl font-bold sm:text-5xl">Your Journey, Your Way.</h1>
          <p className="mt-3 text-lg text-blue-100">
            Discover destinations and plan your trip in one place.
          </p>

          <form onSubmit={handleSearch} className="mx-auto mt-8 flex max-w-xl gap-2 rounded-full bg-white/95 p-1.5 shadow-lg">
            <input
              className="min-w-0 flex-1 border-0 bg-transparent px-4 text-gray-900 focus-visible:shadow-none"
              placeholder="Search a city, country or region"
              aria-label="Search destinations"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
            />
            <button className="rounded-full bg-coral px-6 py-2.5 font-semibold text-white hover:brightness-95">
              Search
            </button>
          </form>
        </div>
      </section>

      <div className="mx-auto max-w-6xl px-4 py-10">
        {user && needsInterests && (
          <div className="mb-8 rounded-lg bg-blue-50 p-4">
            <p className="font-medium text-blue-900">Get suggestions that fit you</p>
            <p className="text-sm text-blue-800">Choose a few interests and we will pick places for you.</p>
            <Link className="mt-2 inline-block text-blue-700 underline" to="/preferences">
              Choose your interests
            </Link>
          </div>
        )}

        <h2 className="text-2xl font-semibold">Popular destinations</h2>
        {featured.length === 0 ? (
          <div className="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3" aria-hidden="true">
            {[0, 1, 2].map((i) => <div key={i} className="skeleton h-72 rounded-xl" />)}
          </div>
        ) : (
          <div className="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {featured.map((d, i) => (
              <Reveal key={d.id} delay={i * 70}>
                <DestinationCard destination={d} />
              </Reveal>
            ))}
          </div>
        )}
        <Link className="mt-4 inline-block text-blue-600" to="/explore">See all destinations &rarr;</Link>

        <h2 className="mt-12 text-2xl font-semibold">Everything in one place</h2>
        {!user && (
          <p className="mt-1 text-gray-600">
            Searching is open to everyone.{' '}
            <Link className="text-blue-600 underline" to="/register">Create a free account</Link> to unlock the rest.
          </p>
        )}
        <div className="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {FEATURES.map((f, i) => (
            <Reveal key={f.title} delay={i * 60}>
              <FeatureCard feature={f} loggedIn={Boolean(user)} />
            </Reveal>
          ))}
        </div>
      </div>
    </div>
  )
}