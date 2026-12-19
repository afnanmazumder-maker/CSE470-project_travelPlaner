import { useEffect, useState } from 'react'
import api from '../api'

// Public holidays on the trip's dates (the backend asks the third-party Nager.Date API).
// `enabled` is false until the trip is loaded and has dates.
export default function useTripHolidays(tripId, enabled) {
  const [data, setData] = useState(null)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    if (!enabled) return
    let ignore = false

    api
      .get(`/my-trips/${tripId}/holidays`)
      .then((res) => {
        if (!ignore) setData(res.data)
      })
      .catch(() => {
        if (!ignore) setData({ holidays: [], unavailable: true })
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
    holidays: data?.holidays ?? [],
    unavailable: data?.unavailable ?? false,
    loading: enabled && data === null,
    retry,
  }
}
