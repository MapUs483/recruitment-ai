<script setup>
import { computed } from 'vue'
import AlertMessage from './AlertMessage.vue'
import { useAnimatedNumber } from '../composables/useAnimatedNumber'
import { clampStaggerDelay } from '../utils/motion'

const props = defineProps({
  result: { type: Object, required: true },
})

const animatedScore = useAnimatedNumber(() => props.result?.score, { duration: 560 })
const animatedConfidence = useAnimatedNumber(() => props.result?.confidence, { duration: 520 })

const pct = (weight) => Math.round((weight || 0) * 100)

const scoreColor = (score) => {
  if (score >= 75) return 'var(--success)'
  if (score >= 50) return 'var(--warning)'
  return 'var(--danger)'
}

const components = computed(() => {
  const r = props.result
  if (!r || r.method !== 'ai' || !r.weights) return []
  return [
    { key: 'skill', label: 'Kỹ năng chuyên môn', score: r.skill_score, weight: r.weights.skill },
    { key: 'experience', label: 'Kinh nghiệm thực tế', score: r.experience_score, weight: r.weights.experience },
    { key: 'education', label: 'Trình độ học vấn', score: r.education_score, weight: r.weights.education },
  ]
})
</script>

<template>
  <div class="match-dossier">
    <AlertMessage v-if="result.notice" type="info" :message="result.notice" />

    <div class="match-dossier-head">
      <div>
        <div class="match-method">
          {{ result.method === 'ai' ? 'Đánh giá AI Matching' : 'Matching cơ bản theo kỹ năng' }}
        </div>
        <div class="match-score-line">
          <span class="match-score-value mono" :style="{ color: scoreColor(result.score) }">
            {{ animatedScore ?? result.score }}%
          </span>
          <span class="muted">độ phù hợp</span>
        </div>
      </div>

      <span v-if="result.method === 'ai' && result.confidence != null" class="badge mono">
        Độ tin cậy {{ animatedConfidence ?? result.confidence }}%
      </span>
    </div>

    <div v-if="components.length" v-auto-animate class="match-criteria-grid">
      <div
        v-for="(item, idx) in components"
        :key="item.key"
        class="match-criterion-card stagger-enter"
        :style="{ '--stagger-delay': `${clampStaggerDelay(idx, 55, 4)}ms` }"
      >
        <div class="match-criterion-label">
          {{ item.label }} <span class="mono">({{ pct(item.weight) }}%)</span>
        </div>
        <div class="match-criterion-score mono" :style="{ color: scoreColor(item.score) }">
          {{ item.score }}/100
        </div>
        <div class="progress" style="margin-top: 8px; height: 6px;">
          <div
            class="progress-bar progress-bar-animated"
            :style="{
              width: `${Math.max(0, Math.min(100, item.score || 0))}%`,
              background: scoreColor(item.score),
              '--stagger-delay': `${clampStaggerDelay(idx, 70, 4)}ms`,
            }"
          ></div>
        </div>
      </div>
    </div>

    <p v-if="result.explanation" class="match-explanation">
      {{ result.explanation }}
    </p>

    <div v-if="(result.matched_skills?.length || 0) > 0 || (result.missing_skills?.length || 0) > 0" v-auto-animate class="match-skills-wrap">
      <div v-if="result.matched_skills?.length" key="matched-skills" class="chips" style="align-items: center;">
        <span class="muted" style="font-size: 13px;">Kỹ năng khớp</span>
        <span v-for="s in result.matched_skills" :key="`m-${s}`" class="badge badge-green">{{ s }}</span>
      </div>
      <div v-if="result.missing_skills?.length" key="missing-skills" class="chips" style="align-items: center;">
        <span class="muted" style="font-size: 13px;">Kỹ năng còn thiếu</span>
        <span v-for="s in result.missing_skills" :key="`x-${s}`" class="badge badge-yellow">{{ s }}</span>
      </div>
    </div>

    <div v-if="result.matched_criteria?.length" class="match-evidence-block">
      <div class="match-evidence-title">Điểm mạnh phù hợp</div>
      <ul v-auto-animate class="match-evidence-list">
        <li v-for="(c, idx) in result.matched_criteria" :key="c.criterion || idx">
          <span class="criterion-name">{{ c.criterion }}:</span> {{ c.evidence }}
        </li>
      </ul>
    </div>

    <div v-if="result.missing_criteria?.length" class="match-evidence-block">
      <div class="match-evidence-title">Điểm cần bổ sung</div>
      <ul v-auto-animate class="match-evidence-list">
        <li v-for="(c, idx) in result.missing_criteria" :key="`${idx}-${c}`">{{ c }}</li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.match-dossier {
  margin-top: 16px;
  padding: 20px;
  border-radius: 12px;
  border: 1px solid var(--border-default);
  border-left: 3px solid var(--accent);
  background: var(--bg-subtle);
}

.match-dossier-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
  margin-bottom: 16px;
}

.match-method {
  font-size: 13px;
  color: var(--text-tertiary);
}

.match-score-line {
  display: flex;
  align-items: baseline;
  gap: 8px;
  margin-top: 4px;
}

.match-score-value {
  font-size: 28px;
  font-weight: 500;
  line-height: 1;
}

.match-criteria-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}

.match-criterion-card {
  padding: 12px;
  border-radius: 8px;
  border: 1px solid var(--border-default);
  background: var(--bg-surface);
}

.match-criterion-label {
  font-size: 13px;
  color: var(--text-tertiary);
  margin-bottom: 4px;
}

.match-criterion-score {
  font-size: 18px;
  font-weight: 500;
}

.match-explanation {
  margin: 0 0 16px;
  color: var(--text-primary);
  font-size: 14px;
  line-height: 1.6;
}

.match-skills-wrap {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 12px;
}

.match-evidence-block {
  margin-top: 12px;
}

.match-evidence-title {
  font-size: 13px;
  font-weight: 500;
  color: var(--text-primary);
  margin-bottom: 8px;
}

.match-evidence-list {
  margin: 0;
  padding-left: 20px;
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 13px;
  color: var(--text-secondary);
}

.criterion-name {
  font-weight: 500;
  color: var(--text-primary);
}
</style>
