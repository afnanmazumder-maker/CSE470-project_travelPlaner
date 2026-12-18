import { useEffect, useState } from 'react'
import { findGallery, findPlaceImage, peekGallery, peekPlaceImage, saveDataOn } from '../wikiImages'

// A single photo URL for a place, or null while loading / when none is found.
// `enabled` lets callers wait until the element is on screen.
export function usePlaceImage(query, { enabled = true, width = 800, skip = false } = {}) {
  const [img, setImg] = useState(() => (query ? peekPlaceImage(query, width) ?? undefined : undefined))

  useEffect(() => {
    if (!enabled || skip || !query || saveDataOn()) return
    let ignore = false
    findPlaceImage(query, width).then((v) => {
      if (!ignore) setImg(v)
    })
    return () => {
      ignore = true
    }
  }, [query, enabled, skip, width])

  return skip ? null : img?.src ?? null
}

// A list of gallery photos for a destination.
export function useGallery(name, country, { enabled = true, max = 9 } = {}) {
  const [photos, setPhotos] = useState(() => peekGallery(name, country) ?? null)
  const [loading, setLoading] = useState(!photos)

  useEffect(() => {
    if (!enabled || !name || saveDataOn()) {
      setLoading(false)
      return
    }
    let ignore = false
    findGallery(name, country, max).then((v) => {
      if (ignore) return
      setPhotos(v)
      setLoading(false)
    })
    return () => {
      ignore = true
    }
  }, [name, country, enabled, max])

  return { photos: photos ?? [], loading }
}
