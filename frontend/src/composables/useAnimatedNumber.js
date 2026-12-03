import { onScopeDispose, ref, watch } from 'vue'
import { createNumberAnimator } from '../utils/motion'

/**
 * Reactively tweens a numeric target whenever source changes.
 * Returns a ref holding null when the target is null/unset, or the animated number.
 */
export function useAnimatedNumber(sourceGetter, options = {}) {
  const { duration = 560, decimals, initialFromZero = true } = options
  const initialRaw = typeof sourceGetter === 'function' ? sourceGetter() : sourceGetter?.value
  const display = ref(initialRaw === null || initialRaw === undefined ? null : initialFromZero ? 0 : Number(initialRaw))

  const animator = createNumberAnimator({
    duration,
    decimals,
    onUpdate: (value) => {
      display.value = value
    },
  })

  watch(
    sourceGetter,
    (nextVal, prevVal) => {
      if (nextVal === null || nextVal === undefined || !Number.isFinite(Number(nextVal))) {
        animator.stop()
        display.value = nextVal ?? null
        return
      }
      const start =
        prevVal === undefined && initialFromZero
          ? 0
          : Number.isFinite(Number(display.value))
            ? Number(display.value)
            : 0
      animator.animateTo(start, Number(nextVal))
    },
    { immediate: true },
  )

  onScopeDispose(() => {
    animator.stop()
  })

  return display
}
