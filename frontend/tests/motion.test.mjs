import test from 'node:test'
import assert from 'node:assert/strict'
import {
  easeOutCubic,
  interpolateNumber,
  clampStaggerDelay,
  countDecimals,
  createNumberAnimator,
} from '../src/utils/motion.js'

test('easeOutCubic clamps inputs to [0, 1] and decelerates cleanly', () => {
  assert.equal(easeOutCubic(-0.5), 0)
  assert.equal(easeOutCubic(0), 0)
  assert.equal(easeOutCubic(1), 1)
  assert.equal(easeOutCubic(1.5), 1)
  // At midpoint t=0.5, easeOutCubic(0.5) = 1 - 0.125 = 0.875 (> 0.5 shows ease-out deceleration)
  assert.equal(easeOutCubic(0.5), 0.875)
})

test('interpolateNumber computes rounded eased intermediates and handles invalid targets safely', () => {
  assert.equal(interpolateNumber(0, 100, 0, 0), 0)
  assert.equal(interpolateNumber(0, 100, 1, 0), 100)
  assert.equal(interpolateNumber(0, 96.5, 0.5, 1), 84.4)
  assert.equal(interpolateNumber(10, Number.NaN, 0.5, 0), 10)
  assert.equal(interpolateNumber(null, 42, 1, 0), 42)
})

test('clampStaggerDelay caps stagger delay so long lists do not stall', () => {
  assert.equal(clampStaggerDelay(-3, 45, 8), 0)
  assert.equal(clampStaggerDelay(0, 45, 8), 0)
  assert.equal(clampStaggerDelay(3, 45, 8), 135)
  assert.equal(clampStaggerDelay(40, 45, 8), 360)
})

test('countDecimals detects integer vs fractional target precision', () => {
  assert.equal(countDecimals(49), 0)
  assert.equal(countDecimals(96.5), 1)
  assert.equal(countDecimals('82.25'), 2)
  assert.equal(countDecimals(null), 0)
})

test('createNumberAnimator snaps immediately under prefersReducedMotion and handles null', () => {
  const seen = []
  let scheduled = 0
  const animator = createNumberAnimator({
    onUpdate: (v) => seen.push(v),
    prefersReducedMotion: () => true,
    requestFrame: () => {
      scheduled += 1
      return 1
    },
  })

  animator.animateTo(0, 96.5)
  animator.animateTo(96.5, null)

  assert.deepEqual(seen, [96.5, null])
  assert.equal(scheduled, 0)
})

test('createNumberAnimator interpolates over frames, cancels superseded animations, and stops cleanly', () => {
  let clock = 100
  let nextId = 1
  const pending = new Map()
  const canceled = []
  const seen = []

  const animator = createNumberAnimator({
    duration: 400,
    onUpdate: (v) => seen.push(v),
    prefersReducedMotion: () => false,
    now: () => clock,
    requestFrame: (cb) => {
      const id = nextId++
      pending.set(id, cb)
      return id
    },
    cancelFrame: (id) => {
      canceled.push(id)
      pending.delete(id)
    },
  })

  const runFrame = (id, ts) => {
    const cb = pending.get(id)
    pending.delete(id)
    cb(ts)
  }

  animator.animateTo(0, 100)
  assert.equal(pending.size, 1)

  // Step halfway (clock 100 -> 300ms => progress 0.5)
  clock = 300
  runFrame(1, clock)
  assert.equal(seen[0], 88)

  // Interrupt mid-flight with new target; frame 2 must be canceled
  animator.animateTo(88, 96.5)
  assert.deepEqual(canceled, [2])

  // Complete at 700ms (start=300, duration=400)
  clock = 700
  const lastId = Math.max(...pending.keys())
  runFrame(lastId, clock)
  assert.equal(seen.at(-1), 96.5)
  assert.equal(pending.size, 0)

  animator.animateTo(0, 50)
  animator.stop()
  assert.equal(pending.size, 0)
})

