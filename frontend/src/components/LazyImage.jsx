import { useState } from 'react'

// <img> with a shimmer placeholder, fade-in on load, and a quiet fallback if it fails.
// Always give the parent a size (aspect ratio or height) so the layout never jumps.
export default function LazyImage({ src, alt, className = '', imgClassName = '', priority = false, fallback = null }) {
  const [state, setState] = useState('loading') // loading | loaded | failed

  return (
    <div className={`relative overflow-hidden ${className}`}>
      {state !== 'loaded' && !(state === 'failed' && fallback) && <div className="skeleton absolute inset-0" aria-hidden="true" />}
      {state === 'failed' && fallback}
      {src && state !== 'failed' && (
        <img
          src={src}
          alt={alt}
          loading={priority ? 'eager' : 'lazy'}
          fetchPriority={priority ? 'high' : 'auto'}
          decoding="async"
          referrerPolicy="no-referrer"
          onLoad={() => setState('loaded')}
          onError={() => setState('failed')}
          data-loaded={state === 'loaded'}
          className={`img-fade absolute inset-0 h-full w-full object-cover ${imgClassName}`}
        />
      )}
    </div>
  )
}
