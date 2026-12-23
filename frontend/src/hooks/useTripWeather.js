import { useEffect, useState } from 'react'
import api from '../api'

// Weather for the trip's days and the best months to visit (the backend asks Open-Meteo).
// `enabled` is false until the trip is loaded and has dates.
export default function useTripWeather(tripId, enabled) {
  const [data, setData] = useState(null)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    if (!enabled) return
    let ignore = false

    api
      .get(`/my-trips/${tripId}/weather`)
      .then((res) => {
        if (!ignore) setData(res.data)
      })
      .catch(() => {
        if (!ignore) setData({ days: [], destinations: [], unavailable: true })
      })

    return () => {
      ignore = true
    }
  }, [tripId, enabled, attempt])

  function retry() {
    setData(null)
    setAttempt((n) => n + 1)
  }

  return {
    days: data?.days ?? [],
    destinations: data?.destinations ?? [],
    unavailable: data?.unavailable ?? false,
    loading: enabled && data === null,
    retry,
  }
}
