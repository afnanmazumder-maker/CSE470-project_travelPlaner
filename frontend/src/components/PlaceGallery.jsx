import { useCallback, useEffect, useRef, useState } from 'react'
import LazyImage from './LazyImage'

function Lightbox({ photos, index, onClose, onIndex }) {
  const closeRef = useRef(null)
  const touchX = useRef(null)
  const photo = photos[index]

  const go = useCallback(
    (dir) => onIndex((index + dir + photos.length) % photos.length),
    [index, photos.length, onIndex],
  )

  useEffect(() => {
    const prevFocus = document.activeElement
    const prevOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    closeRef.current?.focus()

    function onKey(e) {
      if (e.key === 'Escape') onClose()
      else if (e.key === 'ArrowRight') go(1)
      else if (e.key === 'ArrowLeft') go(-1)
    }
    window.addEventListener('keydown', onKey)
    return () => {
      window.removeEventListener('keydown', onKey)
      document.body.style.overflow = prevOverflow
      prevFocus?.focus?.()
    }
  }, [go, onClose])

  // Warm the neighbours so next/previous feels instant.
  useEffect(() => {
    for (const d of [1, -1]) {
      const p = photos[(index + d + photos.length) % photos.length]
      if (p) new Image().src = p.full
    }
  }, [index, photos])

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Photo viewer"
      className="lightbox-in fixed inset-0 z-[1200] flex flex-col bg-black/90 backdrop-blur-sm"
      onClick={onClose}
      onTouchStart={(e) => (touchX.current = e.touches[0].clientX)}
      onTouchEnd={(e) => {
        if (touchX.current == null) return
        const dx = e.changedTouches[0].clientX - touchX.current
        if (Math.abs(dx) > 50) go(dx < 0 ? 1 : -1)
        touchX.current = null
      }}
    >
      <div className="flex items-center justify-between p-4 text-white" onClick={(e) => e.stopPropagation()}>
        <p className="text-sm text-white/80">{index + 1} / {photos.length}</p>
        <button ref={closeRef} className="rounded-full bg-white/10 px-3 py-1 text-xl hover:bg-white/20" aria-label="Close viewer" onClick={onClose}>×</button>
      </div>

      <div className="relative flex min-h-0 flex-1 items-center justify-center px-2 sm:px-16">
        <img
          key={photo.full}
          src={photo.full}
          alt={photo.alt}
          referrerPolicy="no-referrer"
          className="lightbox-in max-h-full max-w-full rounded-lg object-contain"
          onClick={(e) => e.stopPropagation()}
        />
        {photos.length > 1 && (
          <>
            <button className="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-4 py-3 text-2xl text-white hover:bg-white/25 sm:left-6" aria-label="Previous photo" onClick={(e) => { e.stopPropagation(); go(-1) }}>‹</button>
            <button className="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-4 py-3 text-2xl text-white hover:bg-white/25 sm:right-6" aria-label="Next photo" onClick={(e) => { e.stopPropagation(); go(1) }}>›</button>
          </>
        )}
      </div>

      <p className="p-4 text-center text-xs text-white/60" onClick={(e) => e.stopPropagation()}>
        {photo.title} ·{' '}
        <a className="underline" href={photo.page} target="_blank" rel="noreferrer">Source &amp; licence (Wikimedia Commons)</a>
      </p>
    </div>
  )
}

// Mosaic: first photo big, the rest in a grid. Click any to open the lightbox.
export default function PlaceGallery({ photos, loading, name }) {
  const [open, setOpen] = useState(-1)

  if (loading) {
    return (
      <div className="grid h-72 grid-cols-4 grid-rows-2 gap-2 sm:h-96">
        <div className="skeleton col-span-2 row-span-2 rounded-xl" />
        {[0, 1, 2, 3].map((i) => <div key={i} className="skeleton rounded-xl" />)}
      </div>
    )
  }

  if (photos.length < 2) return null

  const shown = photos.slice(0, 5)
  const extra = photos.length - shown.length

  return (
    <>
      <div className="grid h-72 grid-cols-4 grid-rows-2 gap-2 sm:h-96">
        {shown.map((p, i) => (
          <button
            key={p.src}
            type="button"
            onClick={() => setOpen(i)}
            aria-label={`Open photo ${i + 1} of ${name}`}
            className={`group relative overflow-hidden rounded-xl ${i === 0 ? 'col-span-2 row-span-2' : ''}`}
          >
            <LazyImage src={p.src} alt={p.alt} className="h-full w-full" imgClassName="transition-transform duration-700 group-hover:scale-105" />
            {i === shown.length - 1 && extra > 0 && (
              <span className="absolute inset-0 flex items-center justify-center bg-black/45 text-lg font-semibold text-white">+{extra} more</span>
            )}
          </button>
        ))}
      </div>
      {open >= 0 && <Lightbox photos={photos} index={open} onIndex={setOpen} onClose={() => setOpen(-1)} />}
    </>
  )
}
