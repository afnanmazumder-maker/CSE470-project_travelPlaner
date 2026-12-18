import { useEffect, useState } from 'react'

// True once the element has come near the viewport. `once` keeps it true afterwards,
// so images and data are requested lazily but never thrown away.
export default function useInView(ref, { rootMargin = '300px', once = true } = {}) {
  const [seen, setSeen] = useState(false)

  useEffect(() => {
    const el = ref.current
    if (!el) return
    if (typeof IntersectionObserver === 'undefined') {
      setSeen(true)
      return
    }
    const io = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          setSeen(true)
          if (once) io.disconnect()
        } else if (!once) {
          setSeen(false)
        }
      },
      { rootMargin },
    )
    io.observe(el)
    return () => io.disconnect()
  }, [ref, rootMargin, once])

  return seen
}
