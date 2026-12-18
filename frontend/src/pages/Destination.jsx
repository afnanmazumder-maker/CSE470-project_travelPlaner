import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api, { errorMessage } from '../api'
import { useAuth } from '../AuthContext'
import LazyImage from '../components/LazyImage'
import PlaceGallery from '../components/PlaceGallery'
import RecommendationsPanel from '../components/RecommendationsPanel'
import Reveal from '../components/Reveal'
import { useGallery, usePlaceImage } from '../hooks/usePlaceImages'
import { MONTHS } from '../constants'
import { bannerImage, placeholderStyle } from '../imagery'

function AttractionCard({ a, city }) {
  const src = usePlaceImage(`${a.name} ${city}`, { width: 600 })

  return (
    <div className="group flex overflow-hidden rounded-xl bg-white shadow transition-shadow hover:shadow-lg">
      <LazyImage
        src={a.image_url || src}
        alt={a.name}
        className="h-auto w-28 shrink-0 sm:w-44"
        imgClassName="transition-transform duration-700 group-hover:scale-110"
      />
      <div className="min-w-0 flex-1 p-4">
        <div className="flex flex-wrap items-center justify-between gap-x-3">
          <h3 className="font-semibold">{a.name}</h3>
          <span className="text-sm text-gray-500">
            {a.intensity} · popularity {Math.round(a.popularity * 100)}%
          </span>
        </div>
        <div className="mt-2 flex flex-wrap gap-1.5">
          {a.tags.map((t) => (
            <span key={t} className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700">{t}</span>
          ))}
        </div>
      </div>
    </div>
  )
}

export default function Destination() {
  const { id } = useParams()
  const { user } = useAuth()
  const [destination, setDestination] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const { photos, loading: photosLoading } = useGallery(destination?.name, destination?.country, {
    enabled: Boolean(destination),
  })

  useEffect(() => {
    let ignore = false
    setLoading(true)
    setError('')

    api
      .get(`/destinations/${id}`)
      .then((res) => {
        if (!ignore) setDestination(res.data)
      })
      .catch((err) => {
        if (ignore) return
        setError(err.response?.status === 404 ? 'Destination not found.' : errorMessage(err))
      })
      .finally(() => {
        if (!ignore) setLoading(false)
      })

    return () => {
      ignore = true
    }
  }, [id])

  if (loading) return <p className="p-6 text-gray-600">Loading...</p>

  if (error) {
    return (
      <div className="mx-auto max-w-3xl p-6">
        <p className="rounded bg-red-50 p-2 text-red-700">{error}</p>
        <Link className="mt-4 inline-block text-blue-600" to="/explore">Back to explore</Link>
      </div>
    )
  }

  const d = destination
  const banner = bannerImage(d) || photos[0]?.full || null

  return (
    <div className="mx-auto max-w-4xl p-6">
      <Link className="text-blue-600" to="/explore">&larr; Back to explore</Link>

      <div
        className="relative mt-4 h-56 overflow-hidden rounded-2xl sm:h-80"
        style={banner ? undefined : placeholderStyle(d.id)}
      >
        {banner && <img src={banner} alt={d.name} referrerPolicy="no-referrer" decoding="async" fetchPriority="high" className="kenburns h-full w-full object-cover" />}
        <div className="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent" />
        <div className="absolute bottom-4 left-4 text-white">
          <h1 className="text-4xl font-bold sm:text-5xl">{d.name}</h1>
          <p>{d.country} · {d.region}</p>
        </div>
      </div>

      <p className="mt-5 text-lg leading-relaxed text-gray-800">{d.overview}</p>

      <div className="mt-6">
        <PlaceGallery photos={photos} loading={photosLoading && !banner} name={d.name} />
      </div>

      <dl className="mt-8 grid gap-4 rounded-xl bg-white p-5 shadow sm:grid-cols-2">
        <div>
          <dt className="text-sm text-gray-500">Budget level</dt>
          <dd className="font-medium">{d.budget_level} (cost index {d.cost_index}/100)</dd>
        </div>
        <div>
          <dt className="text-sm text-gray-500">Climate</dt>
          <dd className="font-medium">{d.climate}</dd>
        </div>
        <div>
          <dt className="text-sm text-gray-500">Safety rating</dt>
          <dd className="font-medium">{d.safety_rating} out of 5</dd>
        </div>
        <div>
          <dt className="text-sm text-gray-500">Best months</dt>
          <dd className="font-medium">{d.best_months.map((m) => MONTHS[m - 1]).join(', ')}</dd>
        </div>
        {d.cuisine && (
          <div className="sm:col-span-2">
            <dt className="text-sm text-gray-500">Cuisine</dt>
            <dd className="font-medium">{d.cuisine}</dd>
          </div>
        )}
      </dl>

      <h2 className="mt-8 text-2xl font-semibold">Attractions</h2>
      <ul className="mt-3 space-y-3">
        {d.attractions.map((a, i) => (
          <Reveal as="li" key={a.id} delay={i * 50}>
            <AttractionCard a={a} city={d.name} />
          </Reveal>
        ))}
      </ul>

      <h2 className="mt-8 text-2xl font-semibold">Picked for you here</h2>
      <div className="mt-3">
        {user ? (
          <RecommendationsPanel destinationId={d.id} destinationName={d.name} limit={4} />
        ) : (
          <p className="rounded-lg bg-white p-4 text-gray-700 shadow">
            <Link className="text-blue-600 underline" to="/login">Log in</Link> or{' '}
            <Link className="text-blue-600 underline" to="/register">sign up</Link> to see places in {d.name} picked
            for you.
          </p>
        )}
      </div>

      <p className="mt-10 text-center text-xs text-gray-500">
        Photos from Wikipedia and Wikimedia Commons, used under their open licences. Open any photo for its source.
      </p>
    </div>
  )
}