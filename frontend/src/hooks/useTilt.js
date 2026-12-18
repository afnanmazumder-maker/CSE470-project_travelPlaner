import { useEffect } from 'react'

// 3D tilt + moving glare on hover. Writes CSS variables straight onto the element
// (no React state, one rAF per frame), and only on devices with a real hover pointer.
export default function useTilt(ref, { max = 7 } = {}) {
  useEffect(() => {
    const el = ref.current
    if (!el) return
    const fine = window.matchMedia('(hover: hover) and (pointer: fine)').matches
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    if (!fine || reduce) return

    let rect = null
    let raf = 0
    let nx = 0, ny = 0

    function paint() {
      raf = 0
      el.style.setProperty('--rx', `${(-ny * max).toFixed(2)}deg`)
      el.style.setProperty('--ry', `${(nx * max).toFixed(2)}deg`)
      el.style.setProperty('--mx', `${((nx + 1) * 50).toFixed(1)}%`)
      el.style.setProperty('--my', `${((ny + 1) * 50).toFixed(1)}%`)
    }
    function enter() {
      rect = el.getBoundingClientRect()
      el.dataset.active = 'true'
    }
    function move(e) {
      if (!rect) rect = el.getBoundingClientRect()
      nx = ((e.clientX - rect.left) / rect.width) * 2 - 1
      ny = ((e.clientY - rect.top) / rect.height) * 2 - 1
      if (!raf) raf = requestAnimationFrame(paint)
    }
    function leave() {
      el.dataset.active = 'false'
      rect = null
      nx = ny = 0
      cancelAnimationFrame(raf)
      raf = 0
      paint()
    }

    el.addEventListener('pointerenter', enter)
    el.addEventListener('pointermove', move, { passive: true })
    el.addEventListener('pointerleave', leave)
    return () => {
      cancelAnimationFrame(raf)
      el.removeEventListener('pointerenter', enter)
      el.removeEventListener('pointermove', move)
      el.removeEventListener('pointerleave', leave)
    }
  }, [ref, max])
}
