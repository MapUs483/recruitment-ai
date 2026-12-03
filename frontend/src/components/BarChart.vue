<script setup>
import { computed } from 'vue'
import { clampStaggerDelay } from '../utils/motion'

// Biểu đồ cột SVG thuần, dùng thang trung tính và một màu nhấn dẫn dắt.
const props = defineProps({
  title: { type: String, default: '' },
  points: { type: Array, default: () => [] }, // [{ date: 'YYYY-MM-DD', count: n }]
  color: { type: String, default: 'var(--accent)' },
  compact: { type: Boolean, default: false },
})

const W = 640
const H = computed(() => (props.compact ? 160 : 240))
const PAD_L = 36
const PAD_T = 16
const PAD_B = 28

const max = computed(() => Math.max(1, ...props.points.map((p) => p.count)))
const total = computed(() => props.points.reduce((sum, p) => sum + p.count, 0))

const bars = computed(() => {
  const n = props.points.length || 1
  const slot = (W - PAD_L) / n
  const plotH = H.value - PAD_T - PAD_B

  return props.points.map((p, i) => {
    const h = (p.count / max.value) * plotH
    return {
      key: p.date,
      x: PAD_L + i * slot + 2,
      y: H.value - PAD_B - h,
      w: Math.max(2, slot - 4),
      h,
      isLatest: i === props.points.length - 1,
      delay: `${clampStaggerDelay(i, 16, 16)}ms`,
      label: `${shortDate(p.date)}: ${p.count}`,
    }
  })
})

function shortDate(value) {
  const [, month, day] = String(value).split('-')
  return month && day ? `${day}/${month}` : String(value)
}

const firstLabel = computed(() => (props.points.length ? shortDate(props.points[0].date) : ''))
const lastLabel = computed(() => (props.points.length ? shortDate(props.points[props.points.length - 1].date) : ''))
</script>

<template>
  <div class="card chart-card">
    <div class="list-row chart-head">
      <h2>{{ title }}</h2>
      <span class="chart-meta mono">
        Tổng {{ total }} · {{ points.length }} ngày
      </span>
    </div>

    <p v-if="total === 0" class="muted chart-empty">
      Chưa ghi nhận biến động trong khoảng thời gian này
    </p>

    <div class="chart-canvas">
      <svg
        :viewBox="`0 0 ${W} ${H}`"
        role="img"
        :aria-label="`${title}: ${total} trong ${points.length} ngày`"
        class="chart-svg"
      >
        <line :x1="PAD_L" :y1="PAD_T" :x2="W" :y2="PAD_T" stroke="var(--border-subtle)" stroke-dasharray="3 3" />
        <line :x1="PAD_L" :y1="(H - PAD_B + PAD_T) / 2" :x2="W" :y2="(H - PAD_B + PAD_T) / 2" stroke="var(--border-subtle)" stroke-dasharray="3 3" />
        <line :x1="PAD_L" :y1="H - PAD_B" :x2="W" :y2="H - PAD_B" stroke="var(--border-default)" stroke-width="1" />

        <text x="4" :y="PAD_T + 4" class="axis-label">{{ max }}</text>
        <text x="4" :y="H - PAD_B + 2" class="axis-label">0</text>

        <rect
          v-for="bar in bars"
          :key="bar.key"
          :x="bar.x"
          :y="bar.y"
          :width="bar.w"
          :height="bar.h"
          :fill="color"
          :fill-opacity="bar.isLatest ? 1 : 0.72"
          :style="{ '--bar-delay': bar.delay }"
          rx="2"
          ry="2"
          class="chart-bar"
        >
          <title>{{ bar.label }}</title>
        </rect>

        <text :x="PAD_L + 4" :y="H - 8" class="axis-label">{{ firstLabel }}</text>
        <text :x="W - 4" :y="H - 8" class="axis-label" text-anchor="end">{{ lastLabel }}</text>
      </svg>
    </div>
  </div>
</template>

<style scoped>
.chart-card {
  margin-bottom: 0;
}

.chart-head {
  margin-bottom: 12px;
  align-items: baseline;
}

.chart-head h2 {
  margin: 0;
  font-size: 16px;
}

.chart-meta {
  font-size: 12px;
  color: var(--text-tertiary);
}

.chart-empty {
  margin-top: 0;
  margin-bottom: 12px;
  font-size: 13px;
}

.chart-canvas {
  background: var(--bg-subtle);
  border-radius: 8px;
  padding: 12px 8px;
  border: 1px solid var(--border-subtle);
}

.chart-svg {
  width: 100%;
  height: auto;
  display: block;
}

.axis-label {
  font-family: var(--font-mono);
  font-size: 11px;
  fill: var(--text-tertiary);
}

.chart-bar {
  cursor: pointer;
  transform-box: fill-box;
  transform-origin: 50% 100%;
  animation: chartBarGrow 460ms var(--ease-out) both;
  animation-delay: var(--bar-delay, 0ms);
  transition: opacity 150ms cubic-bezier(0.22, 1, 0.36, 1);
}

.chart-bar:hover {
  opacity: 0.85;
}

@keyframes chartBarGrow {
  from {
    transform: scaleY(0);
  }
  to {
    transform: scaleY(1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .chart-bar {
    animation: none;
  }
}
</style>
