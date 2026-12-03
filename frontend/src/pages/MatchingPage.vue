<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import {
  bulkInterviewScreeningApi,
  bulkReviewScreeningApi,
  getBasicMatchingApi,
  getJobApplicationsApi,
  getJobScreeningApi,
  getMyJobsApi,
  moveScreeningApplicationToInterviewApi,
  reviewScreeningApplicationApi,
  runAiMatchingApi,
  runJobScreeningApi,
} from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { useAnimatedNumber } from '../composables/useAnimatedNumber'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const route = useRoute()

const jobs = ref([])
const jobApplications = ref([])
const applicationsLoading = ref(false)
const loading = ref(true)
const running = ref('') // '' | 'basic' | 'ai'
const jobId = ref('')
const cvId = ref('')
const result = ref(null)
const animatedResultScore = useAnimatedNumber(() => result.value?.score, { duration: 560 })
const screening = ref(null)
const screeningStage = ref('')
const screeningSearch = ref('')
const rescreen = ref(false)
const screeningRunning = ref(false)
const screeningLoading = ref(false)
const screeningSuccess = ref('')
const screeningActionId = ref(null)
const screeningBulkBusy = ref(false)
const selectedScreeningIds = ref([])
const error = ref({ message: '', fields: {} })

const pct = (weight) => Math.round(weight * 100)

// Điểm thành phần và trọng số (chỉ có ở kết quả AI)
const components = computed(() => {
  const r = result.value
  if (!r || r.method !== 'ai') return []

  return [
    { key: 'skill', label: 'Kỹ năng chuyên môn', score: r.skill_score, weight: r.weights.skill },
    { key: 'experience', label: 'Kinh nghiệm thực tế', score: r.experience_score, weight: r.weights.experience },
    { key: 'education', label: 'Trình độ học vấn', score: r.education_score, weight: r.weights.education },
  ]
})

const selectedApplication = computed(() =>
  jobApplications.value.find((item) => Number(item.cv.id) === Number(cvId.value)) || null
)

const filteredScreeningResults = computed(() => {
  const rows = screening.value?.results || []
  const q = screeningSearch.value.trim().toLowerCase()
  if (!q) return rows

  return rows.filter(
    (c) =>
      c.candidate_name.toLowerCase().includes(q) ||
      c.cv_title.toLowerCase().includes(q)
  )
})

const actionableResults = computed(() =>
  filteredScreeningResults.value.filter((c) => ['shortlisted', 'reserve', 'reviewed'].includes(c.stage))
)

const allActionableSelected = computed(
  () =>
    actionableResults.value.length > 0 &&
    actionableResults.value.every((c) => selectedScreeningIds.value.includes(c.application_id))
)

const selectedReviewableCount = computed(() =>
  (screening.value?.results || []).filter(
    (c) =>
      selectedScreeningIds.value.includes(c.application_id) &&
      ['shortlisted', 'reserve'].includes(c.stage)
  ).length
)

const selectedInterviewableCount = computed(() =>
  (screening.value?.results || []).filter(
    (c) =>
      selectedScreeningIds.value.includes(c.application_id) &&
      c.stage === 'reviewed'
  ).length
)

onMounted(async () => {
  try {
    jobs.value = await getMyJobsApi()

    // Mở từ danh sách ứng viên: chọn sẵn tin (nếu thuộc công ty mình) và CV.
    const presetJob = Number(route.query.job_id)
    if (presetJob && jobs.value.some((job) => job.id === presetJob)) {
      jobId.value = presetJob

      const presetCv = Number(route.query.cv_id)
      if (presetCv) cvId.value = presetCv
    }
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    loading.value = false
  }

  if (jobId.value) {
    await Promise.all([loadJobApplications(), loadScreening()])
  }

  // Có sẵn tin và CV: Matching cơ bản tự chạy; chấm điểm AI (tốn thời gian, chi phí) chỉ chạy khi có mode=ai.
  if (jobId.value && cvId.value) {
    run(route.query.mode === 'ai' ? 'ai' : 'basic')
  }
})

const screeningStages = [
  { value: '', label: 'Tất cả tầng' },
  { value: 'scored', label: 'Đã chấm, chưa xếp hạng' },
  { value: 'mandatory_failed', label: 'Không đạt điều kiện bắt buộc' },
  { value: 'below_threshold', label: 'Dưới ngưỡng điểm' },
  { value: 'shortlisted', label: 'Đề cử' },
  { value: 'reserve', label: 'Dự bị' },
  { value: 'reviewed', label: 'Đã duyệt' },
  { value: 'interview', label: 'Phỏng vấn' },
  { value: 'rejected', label: 'Từ chối' },
]

function stageLabel(stage) {
  return screeningStages.find((item) => item.value === stage)?.label || stage
}

function scoreBand(score) {
  if (score >= 80) return 'Cao'
  if (score >= 60) return 'Trung bình'
  return 'Thấp'
}

async function loadJobApplications() {
  if (!jobId.value) {
    jobApplications.value = []
    cvId.value = ''
    return
  }

  applicationsLoading.value = true
  try {
    const data = await getJobApplicationsApi(jobId.value, { sort: 'newest' })
    jobApplications.value = data.applications || []

    // Nếu cvId hiện tại không thuộc danh sách ứng viên của job mới chọn thì reset
    if (cvId.value && !jobApplications.value.some((a) => Number(a.cv.id) === Number(cvId.value))) {
      cvId.value = ''
    }
  } catch {
    jobApplications.value = []
  } finally {
    applicationsLoading.value = false
  }
}

async function onJobChange() {
  result.value = null
  screeningSearch.value = ''
  selectedScreeningIds.value = []
  cvId.value = ''
  await Promise.all([loadJobApplications(), loadScreening()])
}

async function loadScreening() {
  if (!jobId.value) {
    screening.value = null
    selectedScreeningIds.value = []
    return
  }

  screeningLoading.value = true
  error.value = { message: '', fields: {} }
  try {
    screening.value = await getJobScreeningApi(jobId.value, screeningStage.value ? { stage: screeningStage.value } : {})
    const validIds = new Set(
      (screening.value?.results || [])
        .filter((c) => ['shortlisted', 'reserve', 'reviewed'].includes(c.stage))
        .map((c) => c.application_id)
    )
    selectedScreeningIds.value = selectedScreeningIds.value.filter((id) => validIds.has(id))
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    screeningLoading.value = false
  }
}

async function runScreening() {
  if (!jobId.value) return
  screeningRunning.value = true
  screeningSuccess.value = ''
  error.value = { message: '', fields: {} }
  try {
    screening.value = await runJobScreeningApi(jobId.value, { rescreen: rescreen.value })
    screeningStage.value = ''
    selectedScreeningIds.value = []
    screeningSuccess.value = `Đã sàng lọc ${screening.value.processed} hồ sơ.`
    await loadJobApplications()
  } catch (e) {
    error.value = parseApiError(e)
    await loadScreening()
  } finally {
    screeningRunning.value = false
  }
}

function toggleSelectAllActionable() {
  if (allActionableSelected.value) {
    const visibleIds = new Set(actionableResults.value.map((c) => c.application_id))
    selectedScreeningIds.value = selectedScreeningIds.value.filter((id) => !visibleIds.has(id))
  } else {
    const merged = new Set([
      ...selectedScreeningIds.value,
      ...actionableResults.value.map((c) => c.application_id),
    ])
    selectedScreeningIds.value = [...merged]
  }
}

function toggleScreeningSelect(applicationId) {
  if (selectedScreeningIds.value.includes(applicationId)) {
    selectedScreeningIds.value = selectedScreeningIds.value.filter((id) => id !== applicationId)
  } else {
    selectedScreeningIds.value = [...selectedScreeningIds.value, applicationId]
  }
}

async function reviewCandidate(candidate, decision) {
  screeningActionId.value = candidate.application_id
  screeningSuccess.value = ''
  error.value = { message: '', fields: {} }
  try {
    await reviewScreeningApplicationApi(jobId.value, candidate.application_id, decision)
    screeningSuccess.value = decision === 'reviewed'
      ? `Đã duyệt hồ sơ ${candidate.candidate_name}.`
      : decision === 'reserve' ? 'Đã chuyển hồ sơ vào danh sách dự bị.' : 'Đã từ chối hồ sơ.'
    await Promise.all([loadScreening(), loadJobApplications()])
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    screeningActionId.value = null
  }
}

async function bulkReview(decision) {
  if (selectedScreeningIds.value.length === 0) return
  screeningBulkBusy.value = true
  screeningSuccess.value = ''
  error.value = { message: '', fields: {} }
  try {
    const res = await bulkReviewScreeningApi(jobId.value, {
      application_ids: selectedScreeningIds.value,
      decision,
    })
    screeningSuccess.value = res.message
    selectedScreeningIds.value = []
    await Promise.all([loadScreening(), loadJobApplications()])
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    screeningBulkBusy.value = false
  }
}

async function sendToInterview(candidate) {
  screeningActionId.value = candidate.application_id
  screeningSuccess.value = ''
  error.value = { message: '', fields: {} }
  try {
    await moveScreeningApplicationToInterviewApi(jobId.value, candidate.application_id)
    screeningSuccess.value = `Đã chuyển ${candidate.candidate_name} sang vòng phỏng vấn.`
    await Promise.all([loadScreening(), loadJobApplications()])
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    screeningActionId.value = null
  }
}

async function bulkInterview() {
  if (selectedScreeningIds.value.length === 0) return
  screeningBulkBusy.value = true
  screeningSuccess.value = ''
  error.value = { message: '', fields: {} }
  try {
    const res = await bulkInterviewScreeningApi(jobId.value, {
      application_ids: selectedScreeningIds.value,
    })
    screeningSuccess.value = res.message
    selectedScreeningIds.value = []
    await Promise.all([loadScreening(), loadJobApplications()])
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    screeningBulkBusy.value = false
  }
}

async function run(method) {
  error.value = { message: '', fields: {} }

  if (!jobId.value || !cvId.value) {
    error.value = { message: 'Vui lòng chọn tin tuyển dụng và ứng viên cần so khớp.', fields: {} }
    return
  }

  running.value = method
  result.value = null

  try {
    const params = { job_id: jobId.value, cv_id: cvId.value }
    result.value = method === 'ai' ? await runAiMatchingApi(params) : await getBasicMatchingApi(params)
    await loadJobApplications()
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    running.value = ''
  }
}
</script>

<template>
  <div style="max-width: 920px; margin: 0 auto;">
    <div style="margin-bottom: 24px;">
      <h1 style="margin-bottom: 8px;">So khớp &amp; Sàng lọc hồ sơ</h1>
      <p class="muted">
        Đánh giá độ tương thích giữa năng lực ứng viên và tiêu chuẩn tuyển dụng kèm bằng chứng từ CV
      </p>
    </div>

    <LoadingState v-if="loading" />

    <template v-else>
      <div v-if="jobs.length === 0" class="card empty">
        <p style="font-weight: 500;">Bạn chưa có tin tuyển dụng nào để so khớp</p>
        <div style="margin-top: 16px;">
          <router-link class="btn btn-sm" :to="{ name: 'recruiter-jobs' }">Đến danh sách tin tuyển dụng</router-link>
        </div>
      </div>

      <!-- Control Card -->
      <div v-else class="card">
        <AlertMessage :message="error.message" />
        <AlertMessage
          v-if="running === 'ai'"
          type="info"
          message="AI đang phân tích và tính điểm hồ sơ. Quá trình này có thể mất vài chục giây."
        />

        <form @submit.prevent="run('basic')" novalidate>
          <div class="form-row" style="margin-bottom: 16px;">
            <div class="form-group" style="margin-bottom: 0;">
              <label for="job">Tin tuyển dụng mục tiêu</label>
              <select id="job" v-model.number="jobId" :class="{ invalid: error.fields.job_id }" @change="onJobChange">
                <option value="">Chọn tin tuyển dụng</option>
                <option v-for="job in jobs" :key="job.id" :value="job.id">{{ job.title }}</option>
              </select>
              <div v-if="error.fields.job_id" class="field-error">{{ error.fields.job_id }}</div>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
              <label for="cv">Ứng viên &amp; CV cần chấm điểm lẻ</label>
              <select
                id="cv"
                v-model.number="cvId"
                :disabled="!jobId || applicationsLoading"
                :class="{ invalid: error.fields.cv_id }"
              >
                <option value="">
                  {{ !jobId ? 'Chọn tin tuyển dụng trước' : applicationsLoading ? 'Đang tải ứng viên...' : jobApplications.length === 0 ? 'Chưa có ứng viên nào ứng tuyển' : 'Chọn ứng viên theo tên & CV' }}
                </option>
                <option v-for="app in jobApplications" :key="app.id" :value="app.cv.id">
                  {{ app.candidate.name }} — {{ app.cv.title }} ({{ app.status_label }}{{ app.matching ? ` · ${app.matching.score}/100` : '' }})
                </option>
              </select>
              <div v-if="error.fields.cv_id" class="field-error">{{ error.fields.cv_id }}</div>
            </div>
          </div>

          <div class="list-row" style="align-items: center; padding-top: 16px; border-top: 1px solid var(--border-subtle);">
            <div class="actions">
              <router-link
                v-if="jobId"
                class="btn btn-secondary btn-sm"
                :to="{ name: 'job-applications', params: { id: jobId } }"
              >
                Danh sách ứng viên
              </router-link>
              <router-link
                v-if="selectedApplication"
                class="btn btn-secondary btn-sm"
                :to="{ name: 'application-cv', params: { id: selectedApplication.id } }"
              >
                Xem CV đang chọn →
              </router-link>
            </div>

            <div class="actions" style="justify-content: flex-end;">
              <button class="btn btn-secondary btn-sm" type="submit" :disabled="!!running || !cvId">
                <svg v-if="running === 'basic'" width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
                  <circle cx="12" cy="12" r="10" stroke-width="2.5" stroke-opacity="0.3" />
                  <path d="M12 2a10 10 0 0 1 10 10" stroke-width="2.5" />
                </svg>
                <span>{{ running === 'basic' ? 'Đang tính...' : 'Matching cơ bản' }}</span>
              </button>
              <button class="btn btn-sm" type="button" :disabled="!!running || !cvId" @click="run('ai')">
                <svg v-if="running === 'ai'" width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
                  <circle cx="12" cy="12" r="10" stroke-width="2.5" stroke-opacity="0.3" />
                  <path d="M12 2a10 10 0 0 1 10 10" stroke-width="2.5" />
                </svg>
                <span>{{ running === 'ai' ? 'Đang phân tích...' : 'Chấm điểm bằng AI' }}</span>
              </button>
            </div>
          </div>
        </form>
      </div>

      <section v-if="jobId" class="screening-section">
        <div class="screening-heading">
          <div>
            <h2 style="margin-bottom: 4px;">Phễu sàng lọc ứng viên</h2>
            <p class="muted">Lọc kỹ năng bắt buộc và điểm sơ bộ trước khi chấm AI; hòa điểm ở vị trí cuối giữ cùng hạng</p>
          </div>
          <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 8px;">
            <button class="btn btn-sm" type="button" :disabled="screeningRunning || screeningLoading" @click="runScreening">
              {{ screeningRunning ? 'Đang sàng lọc...' : 'Chạy sàng lọc' }}
            </button>
            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; font-weight: 400;">
              <input v-model="rescreen" type="checkbox" style="width: auto;" />
              Chấm lại cả hồ sơ đang xem xét
            </label>
          </div>
        </div>

        <AlertMessage type="success" :message="screeningSuccess" />
        <AlertMessage
          v-if="screeningRunning"
          type="info"
          message="Đang sàng lọc hồ sơ và gọi AI cho ứng viên vượt qua bước lọc nhanh."
        />

        <div v-if="screening" class="screening-metrics">
          <div class="screening-metric">
            <span>Đạt điều kiện và ngưỡng</span>
            <strong class="mono">{{ (screening.counts?.shortlisted || 0) + (screening.counts?.reserve || 0) + (screening.counts?.reviewed || 0) + (screening.counts?.interview || 0) }}</strong>
          </div>
          <div class="screening-metric">
            <span>Không đạt bắt buộc</span>
            <strong class="mono">{{ screening.counts?.mandatory_failed || 0 }}</strong>
          </div>
          <div class="screening-metric">
            <span>Dưới ngưỡng</span>
            <strong class="mono">{{ screening.counts?.below_threshold || 0 }}</strong>
          </div>
          <div class="screening-metric">
            <span>Đề cử / mục tiêu</span>
            <strong class="mono">{{ (screening.counts?.shortlisted || 0) + (screening.counts?.reviewed || 0) + (screening.counts?.interview || 0) }} / {{ screening.target }}</strong>
          </div>
        </div>

        <div v-if="screening" class="screening-notes">
          <span>Điểm tối thiểu: <span class="mono" style="font-weight: 500; color: var(--text-primary);">{{ screening.thresholds.minimum }}</span></span>
          <span>Vùng điểm: Cao <span class="mono">≥ {{ screening.thresholds.high }}</span>, Trung bình <span class="mono">{{ screening.thresholds.medium }}–&lt;{{ screening.thresholds.high }}</span>, Thấp <span class="mono">&lt; {{ screening.thresholds.medium }}</span></span>
          <span v-if="screening.shortfall > 0" class="muted">Thiếu {{ screening.shortfall }} hồ sơ đạt chuẩn so với mục tiêu đề cử</span>
        </div>

        <div v-if="screening" class="filter-flex" style="margin-bottom: 16px;">
          <div class="form-group">
            <label for="screening-stage">Lọc theo tầng</label>
            <select id="screening-stage" v-model="screeningStage" @change="loadScreening">
              <option v-for="stage in screeningStages" :key="stage.value" :value="stage.value">{{ stage.label }}</option>
            </select>
          </div>
          <div class="form-group">
            <label for="screening-search">Tìm nhanh trong phễu</label>
            <input
              id="screening-search"
              v-model="screeningSearch"
              type="text"
              placeholder="Tên ứng viên hoặc tiêu đề CV..."
            />
          </div>
        </div>

        <div v-if="actionableResults.length > 0" class="list-row" style="align-items: center; margin-bottom: 12px;">
          <label style="display: inline-flex; align-items: center; gap: 6px; margin: 0; cursor: pointer; font-weight: 500;">
            <input type="checkbox" :checked="allActionableSelected" style="width: auto;" @change="toggleSelectAllActionable" />
            Chọn tất cả hồ sơ cần duyệt ({{ actionableResults.length }})
          </label>
        </div>

        <Transition name="panel-reveal">
          <div v-if="selectedScreeningIds.length > 0" class="card screening-bulk-bar">
            <span style="font-weight: 600;">
              Đã chọn <span class="mono">{{ selectedScreeningIds.length }}</span> hồ sơ
            </span>
            <div class="actions">
              <button
                v-if="selectedReviewableCount > 0"
                class="btn btn-secondary btn-sm"
                type="button"
                :disabled="screeningBulkBusy"
                @click="bulkReview('reviewed')"
              >
                Duyệt ({{ selectedReviewableCount }})
              </button>
              <button
                v-if="selectedReviewableCount > 0"
                class="btn btn-secondary btn-sm"
                type="button"
                :disabled="screeningBulkBusy"
                @click="bulkReview('reserve')"
              >
                Đưa vào dự bị ({{ selectedReviewableCount }})
              </button>
              <button
                v-if="selectedReviewableCount > 0"
                class="btn btn-danger btn-sm"
                type="button"
                :disabled="screeningBulkBusy"
                @click="bulkReview('rejected')"
              >
                Từ chối ({{ selectedReviewableCount }})
              </button>
              <button
                v-if="selectedInterviewableCount > 0"
                class="btn btn-sm"
                type="button"
                :disabled="screeningBulkBusy"
                @click="bulkInterview"
              >
                Chuyển phỏng vấn ({{ selectedInterviewableCount }})
              </button>
              <button
                class="btn btn-secondary btn-sm"
                type="button"
                :disabled="screeningBulkBusy"
                @click="selectedScreeningIds = []"
              >
                Bỏ chọn
              </button>
            </div>
          </div>
        </Transition>

        <div v-if="screeningLoading" class="muted">Đang tải kết quả sàng lọc...</div>
        <div v-else-if="screening && filteredScreeningResults.length === 0" class="card empty">
          {{ screening.results.length === 0 ? 'Chưa có kết quả ở tầng này. Chạy sàng lọc để xử lý các hồ sơ đã nộp' : 'Không có ứng viên nào khớp từ khóa tìm kiếm trong phễu.' }}
        </div>
        <div v-else-if="screening" v-auto-animate class="screening-list">
          <article
            v-for="candidate in filteredScreeningResults"
            :key="candidate.application_id"
            class="card screening-candidate"
            :class="{ 'selected-screening-card': selectedScreeningIds.includes(candidate.application_id) }"
          >
            <div class="screening-candidate-head">
              <div style="display: flex; align-items: flex-start; gap: 10px;">
                <input
                  v-if="['shortlisted', 'reserve', 'reviewed'].includes(candidate.stage)"
                  type="checkbox"
                  :checked="selectedScreeningIds.includes(candidate.application_id)"
                  :aria-label="`Chọn ${candidate.candidate_name}`"
                  style="width: auto; margin-top: 5px; cursor: pointer;"
                  @change="toggleScreeningSelect(candidate.application_id)"
                />
                <div>
                  <h3>{{ candidate.candidate_name }}</h3>
                  <p class="muted">{{ candidate.cv_title }} · <span class="mono">#{{ candidate.application_id }}</span></p>
                </div>
              </div>
              <div class="screening-score">
                <strong class="mono">{{ candidate.score }}</strong><span class="mono">/100 · {{ scoreBand(candidate.score) }}</span>
                <span v-if="candidate.rank" class="badge badge-blue mono">Hạng #{{ candidate.rank }}</span>
                <span class="badge" :class="candidate.stage === 'shortlisted' || candidate.stage === 'reviewed' || candidate.stage === 'interview' ? 'badge-green' : 'badge-blue'">
                  {{ stageLabel(candidate.stage) }}
                </span>
              </div>
            </div>

            <p v-if="candidate.eligibility_reason" class="screening-reason">{{ candidate.eligibility_reason }}</p>
            <p v-if="candidate.confidence !== null" class="muted mono" style="font-size: 13px;">Độ tin cậy đánh giá: {{ candidate.confidence }}%</p>
            <p v-if="candidate.explanation">{{ candidate.explanation }}</p>

            <details v-if="candidate.matched_criteria.length || candidate.missing_criteria.length" class="screening-evidence">
              <summary>Bằng chứng theo tiêu chí</summary>
              <ul>
                <li v-for="(item, index) in candidate.matched_criteria" :key="`matched-${index}`">
                  <strong>{{ typeof item === 'string' ? item : item.criterion }}</strong>
                  <span v-if="typeof item !== 'string'"> — {{ item.evidence }}</span>
                </li>
                <li v-for="(item, index) in candidate.missing_criteria" :key="`missing-${index}`" class="missing-evidence">
                  {{ typeof item === 'string' ? item : item.criterion }}
                </li>
              </ul>
            </details>

            <div class="screening-actions">
              <router-link
                class="btn btn-secondary btn-sm"
                :to="{ name: 'application-cv', params: { id: candidate.application_id } }"
              >
                Xem hồ sơ CV →
              </router-link>
              <template v-if="candidate.stage === 'shortlisted' || candidate.stage === 'reserve'">
                <button class="btn btn-secondary btn-sm" :disabled="screeningActionId === candidate.application_id" @click="reviewCandidate(candidate, 'reviewed')">
                  Duyệt hồ sơ
                </button>
                <button class="btn btn-secondary btn-sm" :disabled="screeningActionId === candidate.application_id" @click="reviewCandidate(candidate, 'reserve')">
                  Đưa vào dự bị
                </button>
                <button class="btn btn-danger btn-sm" :disabled="screeningActionId === candidate.application_id" @click="reviewCandidate(candidate, 'rejected')">
                  Từ chối
                </button>
              </template>
              <template v-else-if="candidate.stage === 'reviewed'">
                <button class="btn btn-sm" :disabled="screeningActionId === candidate.application_id" @click="sendToInterview(candidate)">
                  Chuyển sang phỏng vấn
                </button>
              </template>
            </div>
          </article>
        </div>
      </section>

      <!-- Result Dossier Card -->
      <Transition name="panel-reveal">
        <div v-if="result" class="card match-result-card">
          <div class="list-row" style="align-items: center; margin-bottom: 20px;">
            <h2 style="margin: 0;">{{ result.job_title }}</h2>
            <span class="badge" :class="result.method === 'ai' ? 'badge-blue' : ''">
              {{ result.method === 'ai' ? 'Chấm điểm AI' : 'Matching cơ bản' }}
            </span>
          </div>

          <AlertMessage v-if="result.fallback" type="info" :message="result.notice" style="margin-bottom: 16px;" />

          <!-- Score Meter -->
          <div class="match-meter">
            <div class="muted" style="font-size: 13px; margin-bottom: 8px;">
              Điểm phù hợp tổng hợp
            </div>
            <div class="score" style="margin-bottom: 12px;">
              {{ animatedResultScore ?? result.score }}<span class="mono" style="font-size: 18px; font-weight: 400; color: var(--text-tertiary);"> / 100</span>
            </div>

          <div
            class="progress"
            role="progressbar"
            :aria-valuenow="result.score"
            aria-valuemin="0"
            aria-valuemax="100"
            style="max-width: 440px; margin: 0 auto 12px;"
          >
            <div
              class="progress-bar"
              :style="{
                width: result.score + '%',
                background: result.score >= 70 ? 'var(--success)' : result.score >= 40 ? 'var(--warning)' : 'var(--danger)'
              }"
            ></div>
          </div>

          <p class="muted" style="margin: 0; font-size: 14px;">
            Đáp ứng <span class="mono" style="color: var(--text-primary); font-weight: 500;">{{ result.matched_count }}</span> / <span class="mono" style="color: var(--text-primary); font-weight: 500;">{{ result.total_required }}</span> kỹ năng yêu cầu
          </p>
        </div>

        <!-- Breakdown Components -->
        <template v-if="components.length">
          <h3 style="margin: 24px 0 12px;">Điểm theo tiêu chí đánh giá</h3>
          <div v-for="item in components" :key="item.key" class="score-row">
            <div class="score-row-head">
              <span style="font-weight: 500; color: var(--text-primary);">
                {{ item.label }}
                <span class="muted mono">(Trọng số {{ pct(item.weight) }}%)</span>
              </span>
              <span class="mono" style="color: var(--accent); font-weight: 500;">{{ item.score }} / 100</span>
            </div>
            <div class="progress" role="progressbar" :aria-valuenow="item.score" aria-valuemin="0" aria-valuemax="100">
              <div class="progress-bar progress-bar-animated" :style="{ width: item.score + '%' }"></div>
            </div>
          </div>
        </template>

        <!-- Skill Breakdown -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(280px, 100%), 1fr)); gap: 16px; margin-top: 20px;">
          <div class="skill-panel">
            <div style="color: var(--success); font-size: 14px; font-weight: 500; margin-bottom: 12px;">
              Kỹ năng phù hợp (<span class="mono">{{ result.matched_skills.length }}</span>)
            </div>
            <div v-if="result.matched_skills.length" class="chips">
              <span v-for="name in result.matched_skills" :key="name" class="badge badge-green">
                {{ name }}
              </span>
            </div>
            <p v-else class="muted" style="margin: 0; font-size: 13px;">Chưa có kỹ năng khớp</p>
          </div>

          <div class="skill-panel">
            <div style="color: var(--danger); font-size: 14px; font-weight: 500; margin-bottom: 12px;">
              Kỹ năng còn thiếu (<span class="mono">{{ result.missing_skills.length }}</span>)
            </div>
            <div v-if="result.missing_skills.length" class="chips">
              <span v-for="name in result.missing_skills" :key="name" class="badge badge-red">
                {{ name }}
              </span>
            </div>
            <p v-else class="muted" style="margin: 0; font-size: 13px; color: var(--success);">Đáp ứng đủ kỹ năng yêu cầu</p>
          </div>
        </div>

        <!-- AI Deep Insights -->
        <template v-if="result.method === 'ai'">
          <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border-subtle);">
            <h3 style="margin-bottom: 12px;">Nhận định chi tiết từ AI</h3>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(280px, 100%), 1fr)); gap: 12px; margin-bottom: 16px;">
              <div class="insight-box">
                <h4 style="font-size: 14px; color: var(--success); margin-bottom: 8px; font-weight: 500;">Tiêu chí phù hợp</h4>
                <ul v-if="result.matched_criteria.length" class="criteria-list">
                  <li v-for="(item, index) in result.matched_criteria" :key="index" style="color: var(--text-primary); font-size: 14px;">
                    <span style="font-weight: 500;">{{ typeof item === 'string' ? item : item.criterion }}</span>
                    <span v-if="typeof item !== 'string'" style="color: var(--text-secondary);"> — {{ item.evidence }}</span>
                  </li>
                </ul>
                <p v-else class="muted" style="margin: 0; font-size: 13px;">Không ghi nhận tiêu chí nổi bật</p>
              </div>

              <div class="insight-box">
                <h4 style="font-size: 14px; color: var(--danger); margin-bottom: 8px; font-weight: 500;">Tiêu chí chưa phù hợp</h4>
                <ul v-if="result.missing_criteria.length" class="criteria-list">
                  <li v-for="item in result.missing_criteria" :key="item" style="color: var(--text-secondary); font-size: 14px;">
                    {{ item }}
                  </li>
                </ul>
                <p v-else class="muted" style="margin: 0; font-size: 13px;">Không ghi nhận điểm thiếu hụt</p>
              </div>
            </div>

            <div class="insight-box" style="color: var(--text-primary); font-size: 14px; line-height: 1.65; white-space: pre-line;">
              <div style="font-weight: 500; margin-bottom: 8px;">Giải thích chi tiết</div>
              {{ result.explanation }}
            </div>
          </div>
        </template>

        <p class="hint" style="margin-top: 20px; text-align: center;">
          Kết quả chỉ mang tính tham khảo để hỗ trợ sàng lọc; quyết định tuyển dụng do nhà tuyển dụng đưa ra.
        </p>
      </div>
      </Transition>
    </template>
  </div>
</template>

<style scoped>
.screening-section {
  margin-top: 24px;
}

.screening-heading,
.screening-candidate-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 16px;
}

.screening-metrics {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 12px;
  margin: 16px 0;
}

.screening-metric {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 16px;
  border: 1px solid var(--border-default);
  border-radius: 12px;
  background: var(--bg-surface);
  color: var(--text-tertiary);
  font-size: 13px;
}

.screening-metric strong {
  color: var(--text-primary);
  font-size: 22px;
  font-weight: 500;
}

.screening-notes {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 20px;
  margin: 12px 0 16px;
  color: var(--text-secondary);
  font-size: 13px;
}

.screening-bulk-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
  padding: 12px 16px;
  margin-bottom: 12px;
  border-left: 3px solid var(--accent);
  background: var(--bg-surface-elevated);
}

.selected-screening-card {
  border-color: var(--accent);
}

.screening-list {
  display: grid;
  gap: 12px;
}

.screening-candidate {
  margin: 0;
  padding: 20px;
}

.screening-candidate h3 {
  margin-bottom: 4px;
}

.screening-score {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
  min-width: min(210px, 100%);
}

.screening-score strong {
  font-size: 18px;
  font-weight: 500;
  color: var(--text-primary);
}

.screening-score > span:not(.badge) {
  color: var(--text-tertiary);
  font-size: 13px;
}

.screening-reason {
  margin: 8px 0;
  padding: 8px 12px;
  border-radius: 8px;
  background: var(--warning-bg);
  color: var(--warning);
  border: 1px solid var(--warning-border);
  font-size: 13px;
}

.screening-evidence {
  margin-top: 12px;
  color: var(--text-secondary);
  font-size: 14px;
}

.screening-evidence summary {
  cursor: pointer;
  font-weight: 500;
  color: var(--text-primary);
}

.screening-evidence ul {
  display: grid;
  gap: 8px;
  margin: 12px 0 0 20px;
}

.missing-evidence {
  color: var(--danger);
}

.screening-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 16px;
}

.match-result-card {
  margin-top: 24px;
  border-left: 3px solid var(--accent);
}

.match-meter {
  background: var(--bg-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  padding: 24px;
  text-align: center;
  margin-bottom: 20px;
}

.skill-panel,
.insight-box {
  background: var(--bg-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  padding: 16px;
}

@media (max-width: 640px) {
  .screening-heading,
  .screening-candidate-head {
    flex-direction: column;
  }

  .screening-score {
    justify-content: flex-start;
  }
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
