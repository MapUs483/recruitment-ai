<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  downloadApplicationCvApi,
  getApplicationCvApi,
  getApplicationCvBlobApi,
  getApplicationCvImageBlobApi,
  updateApplicationNoteApi,
  updateApplicationStatusApi,
} from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import {
  APPLICATION_STATUS_OPTIONS,
  formatDateTime,
  matchMethodLabel,
  parseStatusInfo,
  scoreBadgeClass,
  statusBadgeClass,
} from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const route = useRoute()
const router = useRouter()

const applicationId = computed(() => Number(route.params.id))

const data = ref(null)
const loading = ref(true)
const downloading = ref(false)
const errorMessage = ref('')
const statusSuccess = ref('')
const updatingStatus = ref(false)

const noteText = ref('')
const savingNote = ref(false)
const noteSuccess = ref('')

const cvImageUrl = ref('')
const showPdfPreview = ref(false)
const pdfLoading = ref(false)
const pdfPreviewUrl = ref('')
const pdfError = ref('')

let loadSeq = 0

const stageLabels = {
  scored: 'Đã chấm',
  mandatory_failed: 'Thiếu bắt buộc',
  below_threshold: 'Dưới ngưỡng',
  shortlisted: 'Đề cử',
  reserve: 'Dự bị',
  reviewed: 'Đã duyệt',
  interview: 'Phỏng vấn',
  rejected: 'Từ chối',
}

function revokeObjectUrls() {
  if (cvImageUrl.value) {
    URL.revokeObjectURL(cvImageUrl.value)
    cvImageUrl.value = ''
  }
  if (pdfPreviewUrl.value) {
    URL.revokeObjectURL(pdfPreviewUrl.value)
    pdfPreviewUrl.value = ''
  }
}

onBeforeUnmount(() => {
  revokeObjectUrls()
})

const cv = computed(() => data.value?.cv ?? null)
const matching = computed(() => data.value?.matching ?? null)
const neighbors = computed(() => data.value?.neighbors ?? { prev_application_id: null, next_application_id: null })

const hasStructured = computed(
  () => !!cv.value && (cv.value.skills?.length || cv.value.experiences?.length || cv.value.educations?.length),
)

const breakdownComponents = computed(() => {
  const m = matching.value
  if (!m) return []
  const items = []
  if (m.skill_score !== null && m.skill_score !== undefined) {
    items.push({ key: 'skill', label: 'Kỹ năng chuyên môn', score: m.skill_score })
  }
  if (m.experience_score !== null && m.experience_score !== undefined) {
    items.push({ key: 'experience', label: 'Kinh nghiệm thực tế', score: m.experience_score })
  }
  if (m.education_score !== null && m.education_score !== undefined) {
    items.push({ key: 'education', label: 'Trình độ học vấn', score: m.education_score })
  }
  return items
})

async function loadApplication(id) {
  const seq = ++loadSeq
  revokeObjectUrls()
  showPdfPreview.value = false
  pdfLoading.value = false
  pdfError.value = ''
  statusSuccess.value = ''
  noteSuccess.value = ''
  errorMessage.value = ''
  loading.value = true

  try {
    const res = await getApplicationCvApi(id)
    if (seq !== loadSeq) return

    data.value = res
    noteText.value = res.application?.recruiter_note ?? ''

    if (res?.cv?.has_image) {
      try {
        const blob = await getApplicationCvImageBlobApi(id)
        if (seq !== loadSeq) return
        cvImageUrl.value = URL.createObjectURL(blob)
      } catch {
        // Bỏ qua nếu ảnh không tải được
      }
    }
  } catch (e) {
    if (seq !== loadSeq) return
    data.value = null
    errorMessage.value = parseApiError(e).message
  } finally {
    if (seq === loadSeq) loading.value = false
  }
}

watch(
  () => route.params.id,
  (newId) => {
    const parsed = Number(newId)
    if (parsed) loadApplication(parsed)
  },
  { immediate: true },
)

function goToNeighbor(id) {
  if (!id) return
  router.push({ name: 'application-cv', params: { id } })
}

async function changeStatus(event) {
  if (!data.value) return
  const newStatus = event.target.value
  updatingStatus.value = true
  errorMessage.value = ''
  statusSuccess.value = ''

  try {
    const res = await updateApplicationStatusApi(applicationId.value, newStatus)
    data.value.application.status = res.application.status
    data.value.application.status_label = res.application.status_label
    statusSuccess.value = `Đã cập nhật trạng thái hồ sơ: ${res.application.status_label}.`
  } catch (e) {
    event.target.value = data.value.application.status
    errorMessage.value = parseApiError(e).message
  } finally {
    updatingStatus.value = false
  }
}

async function saveNote() {
  if (!data.value) return
  savingNote.value = true
  errorMessage.value = ''
  noteSuccess.value = ''

  try {
    const res = await updateApplicationNoteApi(applicationId.value, noteText.value)
    data.value.application.recruiter_note = res.application.recruiter_note
    noteText.value = res.application.recruiter_note ?? ''
    noteSuccess.value = 'Đã lưu ghi chú nội bộ.'
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    savingNote.value = false
  }
}

async function togglePdfPreview() {
  if (showPdfPreview.value) {
    showPdfPreview.value = false
    return
  }

  pdfError.value = ''
  if (!pdfPreviewUrl.value) {
    const targetId = applicationId.value
    pdfLoading.value = true
    try {
      const blob = await getApplicationCvBlobApi(targetId)
      if (applicationId.value !== targetId) return
      const pdfBlob = blob.type === 'application/pdf' ? blob : new Blob([blob], { type: 'application/pdf' })
      pdfPreviewUrl.value = URL.createObjectURL(pdfBlob)
    } catch (e) {
      pdfError.value = parseApiError(e).message
      return
    } finally {
      pdfLoading.value = false
    }
  }

  showPdfPreview.value = true
}

async function download() {
  downloading.value = true
  errorMessage.value = ''
  try {
    const response = await downloadApplicationCvApi(applicationId.value)
    const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(response.headers['content-disposition'] || '')
    const filename = match ? match[1] : 'cv'

    const url = URL.createObjectURL(response.data)
    const link = document.createElement('a')
    link.href = url
    link.download = filename
    document.body.appendChild(link)
    link.click()
    link.remove()
    URL.revokeObjectURL(url)
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    downloading.value = false
  }
}
</script>

<template>
  <div style="max-width: 860px; margin: 0 auto;">
    <div class="list-row" style="margin-bottom: 1.25rem; align-items: center;">
      <p v-if="data" style="margin: 0;">
        <router-link
          :to="{ name: 'job-applications', params: { id: data.job.id } }"
          style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 600;"
        >
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"></polyline>
          </svg>
          Quay lại danh sách ứng viên
        </router-link>
      </p>
      <p v-else style="margin: 0;">
        <router-link
          :to="{ name: 'recruiter-jobs' }"
          style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 600;"
        >
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"></polyline>
          </svg>
          Quay lại danh sách tin
        </router-link>
      </p>

      <div v-if="data" class="actions">
        <button
          class="btn btn-secondary btn-sm"
          type="button"
          :disabled="!neighbors.prev_application_id || loading"
          @click="goToNeighbor(neighbors.prev_application_id)"
        >
          ← Hồ sơ trước
        </button>
        <button
          class="btn btn-secondary btn-sm"
          type="button"
          :disabled="!neighbors.next_application_id || loading"
          @click="goToNeighbor(neighbors.next_application_id)"
        >
          Hồ sơ tiếp theo →
        </button>
      </div>
    </div>

    <AlertMessage :message="errorMessage" />
    <AlertMessage type="success" :message="statusSuccess" />
    <LoadingState v-if="loading" />

    <template v-else-if="data">
      <!-- Candidate Info Card -->
      <div class="card" style="padding: 2rem; border-radius: 16px; margin-bottom: 1.5rem;">
        <div class="list-row">
          <div style="flex: 1; min-width: min(260px, 100%);">
            <h1 style="margin-bottom: 0.35rem; font-size: 1.75rem;">{{ data.candidate.name }}</h1>
            <div class="job-meta">
              <span>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                {{ data.candidate.email }}
              </span>
              <span v-if="data.candidate.phone">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                {{ data.candidate.phone }}
              </span>
            </div>
            <p style="margin: 0.5rem 0 0; color: var(--text-secondary);">
              Ứng tuyển vị trí: <strong style="color: var(--accent);">{{ data.job.title }}</strong> · Nộp lúc {{ formatDateTime(data.application.applied_at) }}
            </p>
          </div>

          <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 0.6rem; min-width: 190px;">
            <span :class="statusBadgeClass(data.application.status)" style="font-size: 0.9rem; padding: 0.35rem 0.85rem;">
              {{ data.application.status_label }}
            </span>
            <select
              aria-label="Cập nhật trạng thái hồ sơ"
              class="status-select"
              :value="data.application.status"
              :disabled="updatingStatus"
              @change="changeStatus"
            >
              <option v-if="data.application.status === 'submitted'" value="submitted" disabled>Đã nộp</option>
              <option v-for="option in APPLICATION_STATUS_OPTIONS" :key="option.value" :value="option.value">
                {{ option.label }}
              </option>
            </select>
          </div>
        </div>
      </div>

      <!-- Recruiter Internal Note Card -->
      <div class="card" style="padding: 1.5rem; border-radius: 16px; margin-bottom: 1.5rem;">
        <div class="list-row" style="align-items: center; margin-bottom: 0.75rem;">
          <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Ghi chú nội bộ</h2>
            <p class="muted" style="margin: 0.15rem 0 0; font-size: 0.85rem;">
              Chỉ nhà tuyển dụng trong công ty nhìn thấy ghi chú này.
            </p>
          </div>
        </div>
        <AlertMessage type="success" :message="noteSuccess" />
        <textarea
          v-model="noteText"
          rows="3"
          maxlength="2000"
          placeholder="Nhập nhận xét hồ sơ, lịch hẹn hoặc lưu ý phỏng vấn..."
          style="margin-bottom: 0.75rem;"
        ></textarea>
        <div class="list-row" style="align-items: center;">
          <span class="muted mono" style="font-size: 0.8rem;">{{ noteText.length }} / 2000</span>
          <button class="btn btn-sm" type="button" :disabled="savingNote" @click="saveNote">
            {{ savingNote ? 'Đang lưu...' : 'Lưu ghi chú' }}
          </button>
        </div>
      </div>

      <!-- Matching Summary Card -->
      <div class="card" style="padding: 1.5rem; border-radius: 16px; margin-bottom: 1.5rem;">
        <div class="list-row" style="align-items: center; margin-bottom: 1rem;">
          <div>
            <h2 style="margin: 0; font-size: 1.2rem;">Đánh giá mức độ phù hợp</h2>
          </div>
          <div class="actions">
            <router-link
              class="btn btn-secondary btn-sm"
              :to="{ name: 'recruiter-matching', query: { job_id: data.job.id, cv_id: cv.id } }"
            >
              Matching cơ bản
            </router-link>
            <router-link
              class="btn btn-sm"
              :to="{ name: 'recruiter-matching', query: { job_id: data.job.id, cv_id: cv.id, mode: 'ai' } }"
            >
              Chấm điểm AI
            </router-link>
          </div>
        </div>

        <template v-if="matching">
          <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap; margin-bottom: 1rem;">
            <span :class="scoreBadgeClass(matching.score)" style="font-size: 1rem; font-weight: 700; padding: 0.35rem 0.85rem;">
              {{ matching.score }} / 100
            </span>
            <span class="badge">{{ matchMethodLabel(matching.method) }}</span>
            <span v-if="matching.stage && matching.stage !== 'unprocessed'" class="badge badge-blue">
              Phễu: {{ stageLabels[matching.stage] || matching.stage }}
            </span>
            <span v-if="matching.rank" class="badge badge-blue mono">Hạng #{{ matching.rank }}</span>
            <span v-if="matching.confidence !== null && matching.confidence !== undefined" class="badge mono">
              Độ tin cậy {{ matching.confidence }}%
            </span>
          </div>

          <p v-if="matching.eligibility_reason" class="muted" style="margin-bottom: 1rem;">
            {{ matching.eligibility_reason }}
          </p>

          <div v-if="breakdownComponents.length" style="margin-bottom: 1rem;">
            <div v-for="item in breakdownComponents" :key="item.key" class="score-row">
              <div class="score-row-head">
                <span style="font-weight: 500; color: var(--text-primary);">{{ item.label }}</span>
                <span class="mono" style="color: var(--accent); font-weight: 500;">{{ item.score }} / 100</span>
              </div>
              <div class="progress" role="progressbar" :aria-valuenow="item.score" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar progress-bar-animated" :style="{ width: `${item.score}%` }"></div>
              </div>
            </div>
          </div>

          <div v-if="matching.matched_skills?.length || matching.missing_skills?.length" style="display: flex; flex-direction: column; gap: 0.65rem; margin-bottom: 1rem;">
            <div v-if="matching.matched_skills?.length" class="chips" style="align-items: center;">
              <span class="muted" style="font-size: 0.85rem;">Kỹ năng khớp:</span>
              <span v-for="skill in matching.matched_skills" :key="`ms-${skill}`" class="badge badge-green">
                {{ skill }}
              </span>
            </div>
            <div v-if="matching.missing_skills?.length" class="chips" style="align-items: center;">
              <span class="muted" style="font-size: 0.85rem;">Kỹ năng còn thiếu:</span>
              <span v-for="skill in matching.missing_skills" :key="`xs-${skill}`" class="badge badge-red">
                {{ skill }}
              </span>
            </div>
          </div>

          <div v-if="matching.explanation" class="matching-explanation">
            <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.35rem; font-size: 0.9rem;">
              Nhận xét chi tiết
            </div>
            <p style="margin: 0; white-space: pre-line; color: var(--text-secondary); font-size: 0.925rem;">
              {{ matching.explanation }}
            </p>
          </div>
        </template>

        <p v-else class="muted" style="margin: 0;">
          Chưa có kết quả so khớp cho hồ sơ này. Nhấn "Matching cơ bản" hoặc "Chấm điểm AI" để đánh giá ngay.
        </p>
      </div>

      <!-- CV Overview & Download / Inline PDF Preview -->
      <div class="card" style="padding: 1.75rem; border-radius: 16px; margin-bottom: 1.5rem;">
        <div class="list-row" style="align-items: center;">
          <div style="display: flex; align-items: center; gap: 1.15rem; flex-wrap: wrap;">
            <img
              v-if="cvImageUrl"
              :src="cvImageUrl"
              alt="Ảnh CV ứng viên"
              style="
                width: 78px;
                height: 78px;
                border-radius: 14px;
                object-fit: cover;
                border: 2px solid var(--border-default, var(--border));
                flex-shrink: 0;
              "
            />
            <div>
              <h2 style="margin-bottom: 0.35rem; font-size: 1.3rem;">{{ cv.title }}</h2>
              <div style="display: flex; gap: 0.4rem; align-items: center;">
                <span v-if="cv.is_uploaded" class="badge badge-blue">CV tải lên từ file</span>
                <span v-else class="badge badge-green">CV trực tuyến</span>
                <span v-if="cv.is_uploaded" :class="parseStatusInfo(cv.parse_status).cls">
                  {{ parseStatusInfo(cv.parse_status).label }}
                </span>
              </div>
            </div>
          </div>

          <div v-if="cv.is_uploaded" class="actions">
            <button
              v-if="cv.is_pdf"
              class="btn btn-secondary btn-sm"
              type="button"
              :disabled="pdfLoading"
              @click="togglePdfPreview"
            >
              {{ pdfLoading ? 'Đang tải PDF...' : showPdfPreview ? 'Ẩn bản xem trước' : 'Xem trước PDF' }}
            </button>
            <button
              class="btn btn-sm"
              type="button"
              :disabled="downloading"
              @click="download"
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
              {{ downloading ? 'Đang tải file...' : 'Tải file CV gốc' }}
            </button>
          </div>
        </div>

        <AlertMessage :message="pdfError" style="margin-top: 1rem; margin-bottom: 0;" />

        <div
          v-if="showPdfPreview && pdfPreviewUrl"
          style="margin-top: 1.25rem; border-top: 1px solid var(--border-default); padding-top: 1.25rem;"
        >
          <iframe
            :src="pdfPreviewUrl"
            title="Xem trước CV PDF"
            style="width: 100%; height: 640px; border: 1px solid var(--border-default); border-radius: var(--radius-sm); background: var(--bg-subtle);"
          ></iframe>
        </div>

        <p v-if="cv.summary" style="white-space: pre-line; margin-top: 1rem; margin-bottom: 0; color: var(--text-secondary); line-height: 1.7;">
          {{ cv.summary }}
        </p>
      </div>

      <!-- Structured Data -->
      <template v-if="hasStructured">
        <div class="card" style="border-radius: 16px; padding: 1.75rem;">
          <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Kỹ năng chuyên môn</h2>
          <div v-if="cv.skills.length" class="chips" style="gap: 0.6rem;">
            <span v-for="skill in cv.skills" :key="skill.id" class="badge badge-blue" style="font-size: 0.9rem; padding: 0.35rem 0.85rem;">
              {{ skill.name }}
            </span>
          </div>
          <p v-else class="muted">Chưa ghi nhận kỹ năng nào.</p>
        </div>

        <div class="card" style="border-radius: 16px; padding: 1.75rem;">
          <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Kinh nghiệm làm việc</h2>
          <p v-if="!cv.experiences.length" class="muted">Chưa có kinh nghiệm nào.</p>
          <div v-for="exp in cv.experiences" :key="exp.id" class="repeat-item" style="background: var(--bg-surface); border-radius: 12px; margin-bottom: 0.85rem;">
            <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap;">
              <strong style="font-size: 1.05rem; color: var(--text-primary);">{{ exp.position }}</strong>
              <span class="badge badge-blue">{{ Number(exp.years) }} năm kinh nghiệm</span>
            </div>
            <div class="muted" style="margin: 0.2rem 0 0.5rem; font-weight: 500;">
              Tại: <strong style="color: var(--text-secondary);">{{ exp.company }}</strong>
            </div>
            <p v-if="exp.description" style="white-space: pre-line; margin-bottom: 0; color: var(--text-secondary); font-size: 0.925rem;">
              {{ exp.description }}
            </p>
          </div>
        </div>

        <div class="card" style="border-radius: 16px; padding: 1.75rem;">
          <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Học vấn</h2>
          <p v-if="!cv.educations.length" class="muted">Chưa có thông tin học vấn nào.</p>
          <div v-for="edu in cv.educations" :key="edu.id" class="repeat-item" style="background: var(--bg-surface); border-radius: 12px; margin-bottom: 0.85rem;">
            <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap;">
              <strong style="font-size: 1.05rem; color: var(--text-primary);">{{ edu.school }}</strong>
              <span v-if="edu.start_year || edu.end_year" class="badge">
                {{ edu.start_year || '?' }} – {{ edu.end_year || '?' }}
              </span>
            </div>
            <div class="muted" style="margin-top: 0.2rem;">
              Chuyên ngành: <strong style="color: var(--text-secondary);">{{ edu.major }}</strong>
              <span v-if="edu.degree"> · Bằng cấp: {{ edu.degree }}</span>
            </div>
          </div>
        </div>
      </template>

      <!-- Raw text fallback -->
      <div v-if="cv.is_uploaded && !hasStructured" class="card" style="border-radius: 16px; padding: 1.75rem;">
        <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Nội dung văn bản trích xuất từ file CV</h2>
        <pre v-if="cv.raw_text" class="pre-text">{{ cv.raw_text }}</pre>
        <p v-else class="muted">Chưa có nội dung văn bản. Hãy bấm nút "Tải file CV gốc" để xem file đính kèm.</p>
      </div>
    </template>
  </div>
</template>

<style scoped>
.matching-explanation {
  padding: 12px 16px;
  border-radius: var(--radius-sm);
  background: var(--bg-subtle);
  border: 1px solid var(--border-subtle);
}
</style>
