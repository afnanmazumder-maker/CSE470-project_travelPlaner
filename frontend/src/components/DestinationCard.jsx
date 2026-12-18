import { useRef } from 'react'
import { Link } from 'react-router-dom'
import useInView from '../hooks/useInView'
import useTilt from '../hooks/useTilt'
import { usePlaceImage } from '../hooks/usePlaceImages'
import { cardImage, placeholderStyle } from '../imagery'
import LazyImage from './LazyImage'

export default function DestinationCard({ destination: d }) {
  const ref = useRef(null)
  const near = useInView(ref)
  useTilt(ref)

  // Your own image_url wins; otherwise fetch a photo once the card is near the screen.
  const own = cardImage(d)
  const wiki = usePlaceImage(`${d.name} ${d.country}`, { enabled: near, skip: Boolean(own) })
  const image = own || wiki

  return (
    <Link
      ref={ref}
      to={`/destinations/${d.id}`}
      className="tilt group block overflow-hidden rounded-xl bg-white shadow"
    >
      <div className="relative h-44 overflow-hidden">
        <LazyImage
          src={image}
          alt={`${d.name}, ${d.country}`}
          className="h-full w-full"
          imgClassName="transition-transform duration-700 group-hover:scale-110"
          fallback={<div className="absolute inset-0" style={placeholderStyle(d.id)} />}
        />
        <div className="absolute inset-0 bg-gradient-to-t from-black/55 via-black/0 to-transparent" />
        <div className="absolute bottom-3 left-4 right-4 flex items-end justify-between text-white">
          <div>
            <h2 className="font-display text-xl font-bold leading-tight drop-shadow">{d.name}</h2>
            <p className="text-xs text-white/85">{d.country} · {d.region}</p>
          </div>
          <span className="rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold text-blue-800">
            ★ {d.safety_rating}/5
          </span>
        </div>
      </div>

      <div className="p-4">
        <p className="line-clamp-2 text-sm text-gray-700">{d.overview}</p>
        <div className="mt-3 flex flex-wrap items-center gap-1.5">
          {d.themes.slice(0, 3).map((t) => (
            <span key={t} className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700">{t}</span>
          ))}
          <span className="ml-auto text-xs font-medium capitalize text-gray-500">{d.budget_level}</span>
        </div>
      </div>
    </Link>
  )
}
