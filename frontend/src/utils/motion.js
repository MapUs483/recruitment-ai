/**
 * Pure easing and interpolation helpers for UI motion and KPI count-ups.
 */

export function easeOutCubic(t) {
  if (!Number.isFinite(t) || t <= 0) return 0
  if (t >= 1) return 1
  return 1 - Math.pow(1 - t, 3)
}

export function interpolateNumber(from, to, progress, decimals = 0) {
  const safeFrom = Number.isFinite(Number(from)) ? Number(from) : 0
  if (to === null || to === undefined || !Number.isFinite(Number(to))) {
    return safeFrom
  }
  const safeTo = Number(to)
  const eased = easeOutCubic(progress)
  const factor = Math.pow(10, Math.max(0, Math.min(4, Math.trunc(decimals))))
  const raw = safeFrom + (safeTo - safeFrom) * eased
  return Math.round(raw * factor) / factor
}

export function clampStaggerDelay(index, stepMs = 45, maxSteps = 8) {
  const safeIndex = Number.isFinite(Number(index)) ? Number(index) : 0
  const capped = Math.max(0, Math.min(maxSteps, safeIndex))
  return capped * Math.max(0, stepMs)
}

export function countDecimals(value) {
  if (value === null || value === undefined) return 0
  const num = Number(value)
  if (!Number.isFinite(num) || Math.floor(num) === num) return 0
  const text = String(value)
  const dot = text.indexOf('.')
  return dot === -1 ? 0 : Math.min(4, text.length - dot - 1)
}

export function prefersReducedMotion() {
  return (
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches
  )
}

/**
 * Creates a cancelable frame-by-frame number tween driver.
 */
export function createNumberAnimator({
  duration = 520,
  decimals,
  onUpdate,
  prefersReducedMotion: checkReduced = prefersReducedMotion,
  now = () => (typeof performance !== 'undefined' ? performance.now() : Date.now()),
  requestFrame = (cb) => requestAnimationFrame(cb),
  cancelFrame = (id) => cancelAnimationFrame(id),
} = {}) {
  let rafId = null

  function stop() {
    if (rafId !== null) {
      cancelFrame(rafId)
      rafId = null
    }
  }

  function animateTo(from, to) {
    stop()
    if (to === null || to === undefined || !Number.isFinite(Number(to))) {
      onUpdate?.(to ?? null)
      return
    }
    const target = Number(to)
    const start = Number.isFinite(Number(from)) ? Number(from) : 0
    if (checkReduced() || duration <= 0 || start === target) {
      onUpdate?.(target)
      return
    }

    const precision = decimals ?? Math.max(countDecimals(start), countDecimals(target))
    const startTime = now()

    const step = (ts) => {
      const elapsed = Math.max(0, (ts ?? now()) - startTime)
      const progress = Math.min(1, elapsed / duration)
      const current = progress >= 1 ? target : interpolateNumber(start, target, progress, precision)
      onUpdate?.(current)
      if (progress < 1) {
        rafId = requestFrame(step)
      } else {
        rafId = null
      }
    }

    rafId = requestFrame(step)
  }

  return { animateTo, stop }
}
