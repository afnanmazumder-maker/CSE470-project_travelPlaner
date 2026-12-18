import { useEffect, useRef } from 'react'

// The Voyenta wordmark drawn as ~1,300 particles on ONE canvas.
//  - Particles repel from the cursor / finger, then spring back; click or tap bursts them.
//  - Displaced particles warm to the accent colour.
// Performance rules this follows:
//  - no React state in the animation loop (everything lives in refs / typed arrays)
//  - the loop SLEEPS when nothing is moving, so an idle logo costs 0% CPU
//  - paused while off-screen, DPR capped at 2, particle count capped, 2 batched draw passes
//  - prefers-reduced-motion: drawn once, static
export default function InteractiveLogo({
  text = 'Voyenta',
  base = 'rgba(255,255,255,0.92)',
  accent = '#ffb27a',
  className = '',
}) {
  const wrapRef = useRef(null)
  const canvasRef = useRef(null)
  const planeRef = useRef(null)
  const trailRef = useRef(null)

  useEffect(() => {
    const wrap = wrapRef.current
    const canvas = canvasRef.current
    const ctx = canvas.getContext('2d')
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const TAU = Math.PI * 2
    const MAX_PARTICLES = 2400

    let dotR = 1.2
    let dpr = Math.min(window.devicePixelRatio || 1, 2)
    let W = 0, H = 0, n = 0, R = 90, rect = null
    let hx, hy, x, y, vx, vy
    let raf = 0, running = false, onScreen = true, disposed = false, rebuildTimer = 0
    const ptr = { x: -9999, y: -9999, on: false }
    // The plane is not pointer-driven: it flies a fixed path and pushes particles like the cursor does.
    const plane = { on: false, t0: 0, dur: 6000, x: -9999, vx: -9999, y: 0 }
    let flightTimer = 0
    const PLANE_W = 64, PLANE_H = 32

    // Contrail: two straight lines from the engines, fading toward the back like a real one.
    // It has its own canvas as wide as the viewport, because the logo canvas is only as wide
    // as the logo and would clip the trail everywhere else along the flight.
    const tctx = trailRef.current.getContext('2d')
    const trail = { head: 0, alpha: 0 }
    const TRAIL_GAP = 6 // distance of each line from the plane's centre line

    function sizeTrail() {
      const tw = window.innerWidth
      const tc = trailRef.current
      tc.width = tw * dpr
      tc.height = H * dpr
      tc.style.width = `${tw}px`
      tc.style.height = `${H}px`
      tc.style.left = `${-rect.left}px`
      tctx.setTransform(dpr, 0, 0, dpr, 0, 0)
    }

    function updateTrail() {
      if (plane.on) trail.alpha = 1
      else trail.alpha = Math.max(0, trail.alpha - 0.025) // after the plane leaves, the lines fade out
    }

    function drawTrail() {
      tctx.clearRect(0, 0, window.innerWidth, H)
      if (trail.alpha <= 0) return
      const head = trail.head
      const tail = head - Math.min(260, window.innerWidth * 0.4)
      const a = trail.alpha
      tctx.lineCap = 'round'

      for (const side of [-1, 1]) {
        const y = H / 2 + side * TRAIL_GAP
        // soft wide line under a thin bright one
        for (const [width, peak] of [[5, 0.16], [1, 0.5]]) {
          const g = tctx.createLinearGradient(head, 0, tail, 0)
          g.addColorStop(0, `rgba(255,255,255,${peak * a})`)
          g.addColorStop(0.45, `rgba(255,255,255,${peak * 0.45 * a})`)
          g.addColorStop(1, 'rgba(255,255,255,0)')
          tctx.strokeStyle = g
          tctx.lineWidth = width
          tctx.beginPath()
          tctx.moveTo(head, y)
          tctx.lineTo(tail, y)
          tctx.stroke()
        }
      }
    }

    function build() {
      const box = wrap.getBoundingClientRect()
      W = Math.max(1, Math.round(box.width))
      H = Math.max(1, Math.round(box.height))
      rect = box
      canvas.width = W * dpr
      canvas.height = H * dpr
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
      sizeTrail()

      // Rasterise the text once, then turn lit pixels into particles.
      const off = document.createElement('canvas')
      off.width = W
      off.height = H
      const o = off.getContext('2d', { willReadFrequently: true })
      const size = Math.min(H * 0.82, (W / text.length) * 1.75)
      o.font = `700 ${size}px Fraunces, Georgia, serif`
      o.textAlign = 'center'
      o.textBaseline = 'middle'
      o.fillStyle = '#000'
      o.fillText(text, W / 2, H / 2 + size * 0.04)
      const px = o.getImageData(0, 0, W, H).data
      let lit = 0
      for (let i = 3; i < px.length; i += 4) if (px[i] > 140) lit++
      const gap = Math.max(3, Math.ceil(Math.sqrt(lit / MAX_PARTICLES)))

      const hxs = [], hys = []
      for (let yy = 0; yy < H; yy += gap) {
        for (let xx = 0; xx < W; xx += gap) {
          if (px[(yy * W + xx) * 4 + 3] > 140) {
            hxs.push(xx)
            hys.push(yy)
          }
        }
      }
      n = hxs.length
      hx = Float32Array.from(hxs)
      hy = Float32Array.from(hys)
      x = new Float32Array(n)
      y = new Float32Array(n)
      vx = new Float32Array(n)
      vy = new Float32Array(n)
      R = Math.max(70, Math.min(W, H) * 0.5)

      // Intro: particles start scattered and assemble themselves.
      for (let i = 0; i < n; i++) {
        x[i] = reduce ? hx[i] : W / 2 + (Math.random() - 0.5) * W * 1.4
        y[i] = reduce ? hy[i] : H / 2 + (Math.random() - 0.5) * H * 3
      }
      dotR = Math.max(0.9, gap * 0.36)
      draw()
      if (!reduce) wake()
    }

    function draw() {
      ctx.clearRect(0, 0, W, H)
      const r2 = (R * 0.18) ** 2
      // pass 1: particles at rest; pass 2: displaced ones in the accent colour
      for (let pass = 0; pass < 2; pass++) {
        ctx.fillStyle = pass ? accent : base
        ctx.beginPath()
        for (let i = 0; i < n; i++) {
          const dx = x[i] - hx[i], dy = y[i] - hy[i]
          if ((dx * dx + dy * dy > r2) !== (pass === 1)) continue
          ctx.moveTo(x[i] + dotR, y[i])
          ctx.arc(x[i], y[i], dotR, 0, TAU)
        }
        ctx.fill()
      }
    }

    function movePlane(now) {
      const t = (now - plane.t0) / plane.dur
      if (t >= 1) {
        endFlight()
        return
      }
      const viewportX = -PLANE_W + t * (window.innerWidth + PLANE_W * 2)
      plane.vx = viewportX
      trail.head = viewportX - 6 // lines start at the wings
      plane.x = viewportX - rect.left
      plane.y = H / 2
      planeRef.current.style.transform = `translate3d(${plane.x - PLANE_W / 2}px, ${plane.y - PLANE_H / 2}px, 0)`
    }

    function startFlight() {
      if (disposed || reduce) return
      if (!onScreen || !rect) {
        flightTimer = setTimeout(startFlight, 1000)
        return
      }
      updateRect()
      plane.on = true
      plane.t0 = performance.now()
      plane.dur = Math.max(4500, (window.innerWidth + PLANE_W * 2) / 0.28)
      planeRef.current.style.opacity = '1'
      wake()
    }

    function endFlight() {
      plane.on = false
      plane.x = -9999
      if (planeRef.current) planeRef.current.style.opacity = '0'
      flightTimer = setTimeout(startFlight, 2500) // the trail keeps fading out on its own
    }

    function step(now) {
      raf = 0
      if (disposed || !onScreen) {
        running = false
        return
      }
      if (plane.on) {
        movePlane(now)
      }

      updateTrail()
      const R2 = R * R
      const PR = Math.max(60, R * 0.75)
      const PR2 = PR * PR
      let energy = 0
      for (let i = 0; i < n; i++) {
        if (ptr.on) {
          const dx = x[i] - ptr.x, dy = y[i] - ptr.y
          const d2 = dx * dx + dy * dy
          if (d2 < R2 && d2 > 0.01) {
            const d = Math.sqrt(d2)
            const f = 1 - d / R
            const push = f * f * 3.2
            vx[i] += (dx / d) * push
            vy[i] += (dy / d) * push
          }
        }
        if (plane.on) {
          const dx = x[i] - plane.x, dy = y[i] - plane.y
          const d2 = dx * dx + dy * dy
          if (d2 < PR2 && d2 > 0.01) {
            const d = Math.sqrt(d2)
            const f = 1 - d / PR
            const push = f * f * 4
            vx[i] += (dx / d) * push + f * 0.6 // small forward drag in the plane's wake
            vy[i] += (dy / d) * push
          }
        }
        vx[i] += (hx[i] - x[i]) * 0.04
        vy[i] += (hy[i] - y[i]) * 0.04
        vx[i] *= 0.86
        vy[i] *= 0.86
        x[i] += vx[i]
        y[i] += vy[i]
        energy += vx[i] * vx[i] + vy[i] * vy[i] + (hx[i] - x[i]) ** 2 * 0.0004 + (hy[i] - y[i]) ** 2 * 0.0004
      }
      draw()
      drawTrail()

      if (ptr.on || plane.on || trail.alpha > 0 || energy > 0.02 * n * 0.05) {
        raf = requestAnimationFrame(step)
      } else {
        // settled: snap home, draw once, go to sleep
        x.set(hx)
        y.set(hy)
        draw()
        running = false
      }
    }

    function wake() {
      if (running || reduce || disposed || !onScreen) return
      running = true
      raf = requestAnimationFrame(step)
    }

    function updateRect() {
      rect = wrap.getBoundingClientRect()
    }

    function onMove(e) {
      if (reduce) return
      if (!rect) updateRect()
      const px = e.clientX - rect.left
      const py = e.clientY - rect.top
      const near = px > -R && px < W + R && py > -R && py < H + R
      if (near) {
        ptr.x = px
        ptr.y = py
        ptr.on = true
        wake()
      } else if (ptr.on) {
        ptr.on = false
        wake()
      }
    }

    function onLeave() {
      if (ptr.on) {
        ptr.on = false
        wake()
      }
    }

    function onDown(e) {
      if (reduce) return
      updateRect()
      const px = e.clientX - rect.left
      const py = e.clientY - rect.top
      if (px < 0 || px > W || py < 0 || py > H) return
      for (let i = 0; i < n; i++) {
        const dx = x[i] - px, dy = y[i] - py
        const d = Math.sqrt(dx * dx + dy * dy) || 1
        if (d < R * 2) {
          const f = 1 - d / (R * 2)
          vx[i] += (dx / d) * f * 22 + (Math.random() - 0.5) * 4
          vy[i] += (dy / d) * f * 22 + (Math.random() - 0.5) * 4
        }
      }
      wake()
    }

    function onResize() {
      clearTimeout(rebuildTimer)
      rebuildTimer = setTimeout(() => !disposed && build(), 160)
    }

    const io = new IntersectionObserver(([entry]) => {
      onScreen = entry.isIntersecting
      if (onScreen) {
        updateRect()
        wake()
      }
    })
    const ro = new ResizeObserver(onResize)

    // Wait for the display font so the particles trace the real glyphs.
    const fontReady = document.fonts?.load
      ? document.fonts.load('700 100px Fraunces', text).catch(() => {})
      : Promise.resolve()
    fontReady.then(() => {
      if (disposed) return
      build()
      io.observe(wrap)
      ro.observe(wrap)
      if (!reduce) flightTimer = setTimeout(startFlight, 2800) // after the logo has assembled
    })

    window.addEventListener('resize', onResize)
    window.addEventListener('pointermove', onMove, { passive: true })
    window.addEventListener('pointerdown', onDown, { passive: true })
    window.addEventListener('scroll', updateRect, { passive: true })
    document.addEventListener('pointerleave', onLeave)

    return () => {
      disposed = true
      cancelAnimationFrame(raf)
      clearTimeout(rebuildTimer)
      clearTimeout(flightTimer)
      io.disconnect()
      ro.disconnect()
      window.removeEventListener('resize', onResize)
      window.removeEventListener('pointermove', onMove)
      window.removeEventListener('pointerdown', onDown)
      window.removeEventListener('scroll', updateRect)
      document.removeEventListener('pointerleave', onLeave)
    }
  }, [text, base, accent])

  return (
    <div ref={wrapRef} className={`relative ${className}`} style={{ touchAction: 'pan-y' }}>
      <canvas ref={canvasRef} role="img" aria-label={text} className="block h-full w-full" />
      <canvas ref={trailRef} aria-hidden="true" className="pointer-events-none absolute top-0" />
      {/* Decorative plane: moved with transform only; the logo canvas reads its position each frame. */}
      <svg
        ref={planeRef}
        aria-hidden="true"
        viewBox="0 0 64 32"
        width="64"
        height="32"
        fill={base}
        className="pointer-events-none absolute left-0 top-0"
        style={{ opacity: 0, willChange: 'transform' }}
      >
        <path d="M4 16Q4 14.5 8 14.2L52 14Q62 14.5 63 16Q62 17.5 52 18L8 17.8Q4 17.5 4 16Z" />
        <path d="M30 15L22 1L28 1L42 15Z" />
        <path d="M30 17L22 31L28 31L42 17Z" />
        <path d="M10 15L4 7L8 7L15 15Z" />
        <path d="M10 17L4 25L8 25L15 17Z" />
      </svg>
    </div>
  )
}
