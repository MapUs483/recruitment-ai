<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import {
  bulkUpdateApplicationStatusApi,
  exportJobApplicationsCsvApi,
  getJobApplicationsApi,
  getSkillsApi,
  runJobScreeningApi,
  updateApplicationStatusApi,
} from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import {
  APPLICATION_STATUS_LABELS,
  APPLICATION_STATUS_OPTIONS,
  formatDateTime,
  matchMethodLabel,
  parseStatusInfo,
  scoreBadgeClass,
  statusBadgeClass,
} from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import PaginationBar from '../components/PaginationBar.vue'

const route = useRoute()
const jobId = Number(route.params.id)

const job = ref(null)
const applications = ref([])
const skills = ref([])
const loading = ref(true)
const screeningRunning = ref(false)
const bulkUpdating = ref(false)
const exportingCsv = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const updatingId = ref(null)
const selectedIds = ref([])
const page = ref(1)
const perPage = 20
const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: perPage,
  total: 0,
})

const filters = reactive({
  search: '',
  status: '',
  skillId: '',
  parseStatus: '',
  sort: 'newest',
  minScore: '',
})

const applied = ref({
  search: null,
  status: null,
  skillId: null,
  parseStatus: null,
  sort: 'newest',
  minScore: null,
})

let requestSeq = 0 // bỏ qua phản hồi cũ khi người dùng đổi bộ lọc liên tiếp

const isFiltered = computed(() =>
  applied.value.minScore !== null ||
  applied.value.status !== null ||
  applied.value.search !== null ||
  applied.value.skillId !== null ||
  applied.value.parseStatus !== null
)

const allSelected = computed(
  () => applications.value.length > 0 && selectedIds.value.length === applications.value.length
)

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

function buildParams(targetPage = null) {
  const params = { sort: filters.sort }
  if (targetPage !== null) {
    params.page = targetPage
    params.per_page = perPage
  }
  const q = filters.search.trim()
  if (q !== '') params.search = q
  if (filters.status) params.status = filters.status
  if (filters.skillId) params.skill_id = filters.skillId
  if (filters.parseStatus) params.parse_status = filters.parseStatus
  if (String(filters.minScore).trim() !== '') params.min_score = filters.minScore
  return params
}

async function load(targetPage = page.value) {
  const seq = ++requestSeq
  page.value = targetPage
  loading.value = true
  errorMessage.value = ''

  try {
    const data = await getJobApplicationsApi(jobId, buildParams(targetPage))
    if (seq !== requestSeq) return

    job.value = data.job
    applications.value = data.applications || []
    pagination.value = data.pagination || {
      current_page: targetPage,
      last_page: 1,
      per_page: perPage,
      total: applications.value.length,
    }
    page.value = pagination.value.current_page
    const visibleIds = new Set(applications.value.map((item) => item.id))
    selectedIds.value = selectedIds.value.filter((id) => visibleIds.has(id))
    applied.value = {
      search: data.filters.search,
      status: data.filters.status,
      skillId: data.filters.skill_id,
      parseStatus: data.filters.parse_status,
      sort: data.filters.sort,
      minScore: data.filters.min_score,
    }
  } catch (e) {
    if (seq !== requestSeq) return
    errorMessage.value = parseApiError(e).message
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function applyFilters() {
  const raw = String(filters.minScore).trim()

  if (raw !== '') {
    const n = Number(raw)
    if (Number.isNaN(n) || n < 0 || n > 100) {
      errorMessage.value = 'Ngưỡng điểm phải là số từ 0 đến 100.'
      return
    }
  }

  page.value = 1
  load(1)
}

function resetFilters() {
  filters.search = ''
  filters.status = ''
  filters.skillId = ''
  filters.parseStatus = ''
  filters.sort = 'newest'
  filters.minScore = ''
  page.value = 1
  load(1)
}

async function exportCsv() {
  exportingCsv.value = true
  errorMessage.value = ''

  try {
    const response = await exportJobApplicationsCsvApi(jobId, buildParams())
    const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(response.headers['content-disposition'] || '')
    const filename = match ? decodeURIComponent(match[1]) : `ung-vien-job-${jobId}.csv`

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
    exportingCsv.value = false
  }
}

function toggleSelectAll() {
  selectedIds.value = allSelected.value ? [] : applications.value.map((item) => item.id)
}

function toggleSelect(id) {
  if (selectedIds.value.includes(id)) {
    selectedIds.value = selectedIds.value.filter((item) => item !== id)
  } else {
    selectedIds.value = [...selectedIds.value, id]
  }
}

async function runScreeningNow() {
  screeningRunning.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const res = await runJobScreeningApi(jobId)
    successMessage.value = `Đã sàng lọc tự động ${res.processed} hồ sơ mới nộp.`
    await load()
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    screeningRunning.value = false
  }
}

async function bulkChangeStatus(status) {
  if (selectedIds.value.length === 0) return

  bulkUpdating.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const res = await bulkUpdateApplicationStatusApi(jobId, {
      application_ids: selectedIds.value,
      status,
    })
    successMessage.value = res.message
    selectedIds.value = []
    await load()
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    bulkUpdating.value = false
  }
}

onMounted(async () => {
  const [, skillList] = await Promise.all([
    load(),
    getSkillsApi().catch(() => []),
  ])
  skills.value = skillList
})

async function changeStatus(application, event) {
  const newStatus = event.target.value

  updatingId.value = application.id
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const data = await updateApplicationStatusApi(application.id, newStatus)
    application.status = data.application.status
    application.status_label = data.application.status_label
    successMessage.value = `Đã cập nhật hồ sơ của ${application.candidate.name}: ${application.status_label}.`
  } catch (e) {
    event.target.value = application.status // trả ô chọn về trạng thái cũ
    errorMessage.value = parseApiError(e).message
  } finally {
    updatingId.value = null
  }
}
</script>

<template>
  <div>
    <div style="margin-bottom: 1.25rem;">
      <router-link
        :to="{ name: 'recruiter-jobs' }"
        style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 600;"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
        Quay lại danh sách tin tuyển dụng
      </router-link>
    </div>

    <div class="list-row" style="align-items: center; margin-bottom: 1.5rem;">
      <div>
        <h1 style="margin: 0 0 0.25rem;">Danh sách ứng viên</h1>
        <p v-if="job" class="muted" style="font-size: 1rem;">
          Vị trí: <strong style="color: var(--accent);">{{ job.title }}</strong>
        </p>
      </div>

      <div v-if="job" class="actions">
        <button
          class="btn btn-sm"
          type="button"
          :disabled="screeningRunning || loading"
          @click="runScreeningNow"
        >
          {{ screeningRunning ? 'Đang sàng lọc AI...' : 'Chạy sàng lọc tự động' }}
        </button>
        <router-link
          class="btn btn-secondary btn-sm"
          :to="{ name: 'recruiter-matching', query: { job_id: jobId } }"
        >
          Mở phễu sàng lọc chi tiết
        </router-link>
      </div>
    </div>

    <AlertMessage :message="errorMessage" />
    <AlertMessage type="success" :message="successMessage" />
    <AlertMessage
      v-if="screeningRunning"
      type="info"
      message="Đang chạy phễu sàng lọc kỹ năng và chấm điểm AI cho các hồ sơ mới nộp..."
    />

    <!-- Multi-criteria Filter Bar -->
    <form v-if="job" class="card" style="padding: 1.25rem; margin-bottom: 1.25rem;" @submit.prevent="applyFilters">
      <div class="form-row" style="margin-bottom: 12px;">
        <div class="form-group" style="margin-bottom: 0;">
          <label for="search-q">Tìm ứng viên / CV</label>
          <input
            id="search-q"
            v-model="filters.search"
            type="text"
            placeholder="Tên, email hoặc tiêu đề CV..."
          />
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label for="status-filter">Trạng thái hồ sơ</label>
          <select id="status-filter" v-model="filters.status" @change="applyFilters">
            <option value="">Tất cả trạng thái</option>
            <option v-for="(label, key) in APPLICATION_STATUS_LABELS" :key="key" :value="key">
              {{ label }}
            </option>
          </select>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label for="skill-filter">Kỹ năng trong CV</label>
          <select id="skill-filter" v-model="filters.skillId" @change="applyFilters">
            <option value="">Tất cả kỹ năng</option>
            <option v-for="skill in skills" :key="skill.id" :value="skill.id">
              {{ skill.name }}
            </option>
          </select>
        </div>
      </div>

      <div class="filter-flex">
        <div class="form-group">
          <label for="parse-filter">Phân tích CV</label>
          <select id="parse-filter" v-model="filters.parseStatus" @change="applyFilters">
            <option value="">Tất cả</option>
            <option value="success">Đã phân tích</option>
            <option value="pending">Chưa phân tích</option>
            <option value="failed">Phân tích thất bại</option>
          </select>
        </div>

        <div class="form-group">
          <label for="min-score">Điểm phù hợp tối thiểu (0 - 100)</label>
          <input
            id="min-score"
            v-model="filters.minScore"
            type="number"
            min="0"
            max="100"
            step="1"
            placeholder="Ví dụ: 70"
          />
        </div>

        <div class="form-group">
          <label for="sort">Sắp xếp theo</label>
          <select id="sort" v-model="filters.sort" @change="applyFilters">
            <option value="newest">Thời gian nộp mới nhất</option>
            <option value="score_desc">Điểm matching giảm dần</option>
            <option value="score_asc">Điểm matching tăng dần</option>
          </select>
        </div>

        <div class="actions" style="margin-bottom: 1px;">
          <button class="btn btn-sm" type="submit" :disabled="loading">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon></svg>
            Lọc ứng viên
          </button>
          <button class="btn btn-secondary btn-sm" type="button" :disabled="loading" @click="resetFilters">
            Xóa lọc
          </button>
          <button class="btn btn-secondary btn-sm" type="button" :disabled="loading || exportingCsv" @click="exportCsv">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
            {{ exportingCsv ? 'Đang xuất...' : 'Xuất CSV' }}
          </button>
        </div>
      </div>
    </form>

    <LoadingState v-if="loading" />

    <template v-else-if="job">
      <div class="list-row" style="align-items: center; margin-bottom: 1rem;">
        <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
          <label
            v-if="applications.length > 0"
            style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer; margin: 0; font-weight: 500;"
          >
            <input type="checkbox" :checked="allSelected" @change="toggleSelectAll" style="width: auto;" />
            Chọn tất cả ({{ applications.length }})
          </label>
          <span class="muted" style="font-weight: 500;">
            Hiển thị <strong style="color: var(--text);">{{ applications.length }}</strong> /
            <strong style="color: var(--text);">{{ pagination.total }}</strong> hồ sơ
            <span v-if="applied.minScore !== null"> (≥ {{ applied.minScore }} điểm)</span>
          </span>
        </div>
        <span v-if="applied.minScore !== null" class="hint" style="margin: 0;">
          * Hồ sơ chưa chấm điểm bị ẩn khi lọc theo điểm tối thiểu.
        </span>
      </div>

      <!-- Bulk Actions Bar -->
      <Transition name="panel-reveal">
        <div v-if="selectedIds.length > 0" class="card bulk-bar">
          <span style="font-weight: 600;">
            Đã chọn <span class="mono">{{ selectedIds.length }}</span> hồ sơ
          </span>
          <div class="actions">
            <button
              class="btn btn-secondary btn-sm"
              type="button"
              :disabled="bulkUpdating"
              @click="bulkChangeStatus('reviewing')"
            >
              Đang xem xét
            </button>
            <button
              class="btn btn-sm"
              type="button"
              :disabled="bulkUpdating"
              @click="bulkChangeStatus('interview')"
            >
              Chuyển phỏng vấn
            </button>
            <button
              class="btn btn-danger btn-sm"
              type="button"
              :disabled="bulkUpdating"
              @click="bulkChangeStatus('rejected')"
            >
              Từ chối hàng loạt
            </button>
            <button
              class="btn btn-secondary btn-sm"
              type="button"
              :disabled="bulkUpdating"
              @click="selectedIds = []"
            >
              Bỏ chọn
            </button>
          </div>
        </div>
      </Transition>

      <div v-if="applications.length === 0" class="card empty">
        <div style="width: 56px; height: 56px; margin: 0 auto 1rem; border-radius: 50%; background: var(--bg-subtle); color: var(--text-tertiary); display: flex; align-items: center; justify-content: center;">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
            <circle cx="9" cy="7" r="4"></circle>
          </svg>
        </div>
        <p style="font-weight: 600; margin-bottom: 0.25rem;">
          {{ isFiltered ? 'Không có hồ sơ nào khớp bộ lọc hiện tại.' : 'Chưa có ứng viên nào ứng tuyển cho vị trí này.' }}
        </p>
        <p v-if="isFiltered" class="muted">Hãy thử điều chỉnh điều kiện lọc hoặc nhấn Xóa lọc.</p>
      </div>

      <div v-else v-auto-animate class="grid" style="grid-template-columns: 1fr; gap: 1rem;">
        <div
          v-for="application in applications"
          :key="application.id"
          class="card"
          :class="{ 'selected-card': selectedIds.includes(application.id) }"
          style="padding: 1.35rem;"
        >
          <div class="list-row">
            <!-- Left Info -->
            <div style="flex: 1; min-width: min(280px, 100%);">
              <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap; margin-bottom: 0.35rem;">
                <input
                  type="checkbox"
                  :checked="selectedIds.includes(application.id)"
                  :aria-label="`Chọn hồ sơ của ${application.candidate.name}`"
                  style="width: auto; cursor: pointer;"
                  @change="toggleSelect(application.id)"
                />
                <h2 class="job-title" style="margin: 0; font-size: 1.2rem;">
                  {{ application.candidate.name }}
                </h2>
                <span :class="statusBadgeClass(application.status)">
                  {{ application.status_label }}
                </span>
                <span v-if="application.matching?.stage && application.matching.stage !== 'unprocessed'" class="badge badge-blue">
                  Phễu: {{ stageLabels[application.matching.stage] || application.matching.stage }}
                </span>
              </div>

              <div class="job-meta" style="margin-bottom: 0.65rem;">
                <span>
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                  {{ application.candidate.email }}
                </span>
                <span v-if="application.candidate.phone">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                  {{ application.candidate.phone }}
                </span>
                <span>
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                  Nộp lúc {{ formatDateTime(application.applied_at) }}
                </span>
              </div>

              <!-- CV name & AI parse status -->
              <p style="margin: 0 0 0.5rem; font-size: 0.925rem;">
                CV đính kèm: <strong>{{ application.cv.title }}</strong>
                <span v-if="application.cv.is_uploaded" class="badge badge-blue" style="margin-left: 0.35rem;">File</span>
                <span v-else class="badge badge-green" style="margin-left: 0.35rem;">Online</span>
                <span
                  v-if="application.cv.is_uploaded"
                  :class="parseStatusInfo(application.cv.parse_status).cls"
                  style="margin-left: 0.35rem;"
                >
                  {{ parseStatusInfo(application.cv.parse_status).label }}
                </span>
              </p>

              <!-- CV skills preview -->
              <div v-if="application.cv.skills?.length" class="chips" style="margin: 0.5rem 0;">
                <span
                  v-for="skill in application.cv.skills.slice(0, 6)"
                  :key="skill.id"
                  class="badge"
                >
                  {{ skill.name }}
                </span>
                <span v-if="application.cv.skills.length > 6" class="badge">
                  +{{ application.cv.skills.length - 6 }}
                </span>
              </div>

              <!-- Matching score -->
              <div style="display: flex; align-items: center; gap: 0.5rem; margin-top: 0.65rem;">
                <span class="muted" style="font-size: 0.9rem;">Điểm phù hợp:</span>
                <template v-if="application.matching">
                  <span :class="scoreBadgeClass(application.matching.score)" style="font-size: 0.95rem; font-weight: 700;">
                    {{ application.matching.score }} / 100
                  </span>
                  <span class="badge" style="font-size: 0.75rem;">
                    {{ matchMethodLabel(application.matching.method) }}
                  </span>
                </template>
                <span v-else class="badge" style="color: var(--text-tertiary);">Chưa đánh giá</span>
              </div>

              <!-- Recruiter internal note snippet -->
              <div v-if="application.recruiter_note" class="note-snippet">
                <span class="muted" style="font-weight: 600; font-size: 0.8rem;">Ghi chú nội bộ:</span>
                <span class="clamp-2">{{ application.recruiter_note }}</span>
              </div>
            </div>

            <!-- Right Actions & Status Control -->
            <div style="display: flex; flex-direction: column; gap: 0.65rem; min-width: min(190px, 100%); flex: 0 1 auto;">
              <div>
                <label :for="`status-${application.id}`" class="muted" style="display: block; font-size: 0.825rem; font-weight: 600; margin-bottom: 0.25rem;">
                  Chuyển trạng thái
                </label>
                <select
                  :id="`status-${application.id}`"
                  class="status-select"
                  style="width: 100%;"
                  :value="application.status"
                  :disabled="updatingId === application.id"
                  @change="changeStatus(application, $event)"
                >
                  <option v-if="application.status === 'submitted'" value="submitted" disabled>Đã nộp</option>
                  <option v-for="option in APPLICATION_STATUS_OPTIONS" :key="option.value" :value="option.value">
                    {{ option.label }}
                  </option>
                </select>
              </div>

              <div class="actions" style="flex-direction: column; align-items: stretch; gap: 0.45rem;">
                <router-link
                  class="btn btn-sm"
                  :to="{ name: 'application-cv', params: { id: application.id } }"
                >
                  Xem hồ sơ CV →
                </router-link>
                <router-link
                  class="btn btn-secondary btn-sm"
                  :to="{ name: 'recruiter-matching', query: { job_id: jobId, cv_id: application.cv.id } }"
                >
                  Matching cơ bản
                </router-link>
                <router-link
                  class="btn btn-secondary btn-sm"
                  :to="{ name: 'recruiter-matching', query: { job_id: jobId, cv_id: application.cv.id, mode: 'ai' } }"
                >
                  Chấm điểm AI
                </router-link>
              </div>
            </div>
          </div>
        </div>
      </div>

      <PaginationBar
        :page="pagination.current_page"
        :last-page="pagination.last_page"
        @change="load"
      />
    </template>
  </div>
</template>

<style scoped>
.bulk-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
  padding: 12px 16px;
  margin-bottom: 1rem;
  border-left: 3px solid var(--accent);
  background: var(--bg-surface-elevated);
}

.selected-card {
  border-color: var(--accent);
}

.note-snippet {
  margin-top: 0.65rem;
  padding: 0.5rem 0.75rem;
  border-radius: var(--radius-sm);
  background: var(--bg-subtle);
  border-left: 3px solid var(--accent);
  font-size: 0.875rem;
  color: var(--text-secondary);
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
}
</style>
