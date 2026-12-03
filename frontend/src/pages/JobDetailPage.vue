<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { applyApi, getCvsApi, getJobApi, getMyApplicationsApi, runCandidateAiMatchingApi } from '../api/endpoints'
import { useAuthStore } from '../stores/auth'
import { parseApiError } from '../utils/errors'
import { formatDate, statusBadgeClass } from '../utils/display'
import AiMatchSummary from '../components/AiMatchSummary.vue'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const route = useRoute()
const auth = useAuthStore()

const job = ref(null)
const loading = ref(true)
const errorMessage = ref('')

// Khối ứng tuyển (chỉ ứng viên)
const cvs = ref([])
const cvId = ref('')
const myApplication = ref(null)
const loadingApply = ref(false)
const applying = ref(false)
const applyError = ref('')
const applySuccess = ref('')

// Kiểm tra độ phù hợp bằng AI (chỉ ứng viên)
const aiLoading = ref(false)
const aiResult = ref(null)
const aiError = ref('')

const IMPORTANCE = { 1: 'Thấp', 2: 'Trung bình', 3: 'Cao' }

const isCandidate = computed(() => auth.isLoggedIn && auth.role === 'candidate')

// Hiện khối ứng tuyển cho khách (mời đăng nhập) và ứng viên, khi tin còn mở.
const showApply = computed(
  () => job.value?.status === 'open' && (!auth.isLoggedIn || isCandidate.value),
)

// Chỉ tạo liên kết khi website bắt đầu bằng http(s), tránh các scheme nguy hiểm như javascript:
const website = computed(() => {
  const url = job.value?.company?.website
  return url && /^https?:\/\//i.test(url) ? url : null
})

const sortedSkills = computed(() =>
  [...(job.value?.skills ?? [])].sort((a, b) => (b.pivot?.importance ?? 2) - (a.pivot?.importance ?? 2)),
)

async function loadApplyData() {
  loadingApply.value = true
  try {
    const [cvList, applications] = await Promise.all([getCvsApi(), getMyApplicationsApi()])
    cvs.value = cvList
    myApplication.value = applications.find((a) => a.job.id === job.value.id) ?? null
    if (cvList.length) cvId.value = cvList[0].id // CV mới nhất
  } catch (e) {
    applyError.value = parseApiError(e).message
  } finally {
    loadingApply.value = false
  }
}

onMounted(async () => {
  try {
    job.value = await getJobApi(route.params.id)
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }

  if (job.value && job.value.status === 'open' && isCandidate.value) {
    await loadApplyData()
  }
})

async function apply() {
  applyError.value = ''
  applySuccess.value = ''

  if (!cvId.value) {
    applyError.value = 'Vui lòng chọn CV để ứng tuyển.'
    return
  }

  applying.value = true
  try {
    const data = await applyApi({ job_id: job.value.id, cv_id: cvId.value })
    myApplication.value = data.application
    applySuccess.value = data.message
  } catch (e) {
    const err = parseApiError(e)
    applyError.value = err.fields.cv_id || err.fields.job_id || err.message

    // Đã ứng tuyển ở phiên khác: tải lại để hiện trạng thái hiện tại.
    if (err.status === 409) await loadApplyData()
  } finally {
    applying.value = false
  }
}

async function checkAiFit() {
  aiError.value = ''
  const targetCvId = cvId.value || myApplication.value?.cv?.id || cvs.value[0]?.id
  if (!targetCvId) {
    aiError.value = 'Vui lòng chọn CV để AI đánh giá độ phù hợp.'
    return
  }

  aiLoading.value = true
  try {
    aiResult.value = await runCandidateAiMatchingApi({
      job_id: job.value.id,
      cv_id: targetCvId,
    })
  } catch (e) {
    aiError.value = parseApiError(e).message
  } finally {
    aiLoading.value = false
  }
}
</script>

<template>
  <div style="max-width: 860px; margin: 0 auto;">
    <div style="margin-bottom: 1.5rem;">
      <router-link to="/jobs" style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 400; color: #0071e3; font-size: 0.95rem;">
        ‹ Quay lại danh sách việc làm
      </router-link>
    </div>

    <AlertMessage :message="errorMessage" />
    <LoadingState v-if="loading" />

    <template v-else-if="job">
      <AlertMessage v-if="job.status === 'closed'" type="info" message="Tin này đã đóng tuyển và chỉ chủ tin nhìn thấy." />
      <AlertMessage v-if="job.is_hidden" type="info" message="Tin này đang bị quản trị viên ẩn nên ứng viên không nhìn thấy. Vui lòng liên hệ quản trị viên nếu cần xem xét lại." />

      <!-- Job Top Header Card -->
      <div class="card" style="border-radius: 20px; padding: 2.25rem; margin-bottom: 1.5rem;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap;">
          <div>
            <h1 style="margin-bottom: 0.5rem; font-size: 2rem; font-weight: 700;">{{ job.title }}</h1>
            <div class="job-meta" style="margin-bottom: 0; font-size: 0.95rem;">
              <span v-if="job.company" style="font-weight: 600; color: #1d1d1f;">
                {{ job.company.name }}
              </span>
              <span v-if="job.location">
                {{ job.location }}
              </span>
              <span v-if="job.salary" class="badge badge-green" style="font-weight: 600; font-size: 0.85rem;">
                {{ job.salary }}
              </span>
              <span>
                Đăng ngày {{ formatDate(job.created_at) }}
              </span>
            </div>
          </div>
          <div>
            <span v-if="job.status === 'open'" class="badge badge-green" style="font-size: 0.85rem; padding: 0.35rem 0.85rem;">
              Đang tuyển
            </span>
            <span v-else class="badge" style="font-size: 0.85rem; padding: 0.35rem 0.85rem;">
              Đã đóng
            </span>
          </div>
        </div>
      </div>

      <!-- Apply Card - Apple Style -->
      <div v-if="showApply" class="card" style="border-radius: 20px; padding: 2rem; margin-bottom: 1.5rem; background: #ffffff;">
        <h2 style="font-size: 1.35rem; margin-bottom: 0.85rem; font-weight: 600;">Ứng tuyển vị trí này</h2>

        <p v-if="!auth.isLoggedIn" style="margin: 0; color: #515154;">
          Vui lòng
          <router-link :to="{ name: 'login', query: { redirect: route.fullPath } }" style="color: #0071e3; font-weight: 500;">đăng nhập</router-link>
          bằng tài khoản ứng viên để nộp hồ sơ, hoặc
          <router-link to="/register" style="color: #0071e3; font-weight: 500;">đăng ký tài khoản mới</router-link>.
        </p>

        <template v-else>
          <LoadingState v-if="loadingApply" text="Đang tải danh sách CV..." />

          <template v-else>
            <AlertMessage :message="applyError" />
            <AlertMessage type="success" :message="applySuccess" />

            <div v-if="myApplication" style="background: #eafaf1; padding: 1.25rem; border-radius: 14px; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
              <div>
                <span style="color: #1b8743; font-weight: 600;">Bạn đã ứng tuyển vị trí này.</span>
                <div style="margin-top: 0.25rem;">
                  Trạng thái: <span :class="statusBadgeClass(myApplication.status)">{{ myApplication.status_label }}</span>
                </div>
              </div>
              <router-link to="/my-applications" style="color: #0071e3; font-weight: 500;">
                Xem danh sách đã ứng tuyển ›
              </router-link>
            </div>

            <div v-else-if="cvs.length === 0" style="background: #f5f5f7; padding: 1.5rem; border-radius: 16px;">
              <p style="font-weight: 600; margin-bottom: 0.35rem;">Bạn chưa có hồ sơ CV nào.</p>
              <p class="muted" style="margin-bottom: 1rem;">Hãy tạo CV trực tuyến hoặc tải lên file CV để nộp đơn.</p>
              <div class="actions">
                <router-link class="btn btn-sm" to="/cvs/create">Tạo CV trực tuyến</router-link>
                <router-link class="btn btn-secondary btn-sm" to="/cvs/upload">Tải file CV</router-link>
              </div>
            </div>

            <form v-else @submit.prevent="apply" novalidate style="max-width: 520px;">
              <div class="form-group">
                <label for="apply-cv">Chọn CV dùng để ứng tuyển</label>
                <select id="apply-cv" v-model.number="cvId" @change="aiResult = null">
                  <option v-for="cv in cvs" :key="cv.id" :value="cv.id">
                    {{ cv.title }}{{ cv.is_uploaded ? ' (CV file tải lên)' : ' (CV trực tuyến)' }}
                  </option>
                </select>
              </div>
              <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center;">
                <button class="btn" type="submit" :disabled="applying" style="padding: 0.75rem 2rem; border-radius: 9999px;">
                  {{ applying ? 'Đang nộp đơn...' : 'Nộp hồ sơ ngay' }}
                </button>
                <button
                  class="btn btn-secondary"
                  type="button"
                  :disabled="aiLoading"
                  @click="checkAiFit"
                  style="border-radius: 9999px;"
                >
                  {{ aiLoading ? 'AI đang phân tích...' : 'Kiểm tra độ phù hợp bằng AI' }}
                </button>
              </div>
            </form>

            <!-- Cho phép kiểm tra lại độ phù hợp kể cả khi đã ứng tuyển -->
            <div v-if="myApplication && cvs.length > 0" style="margin-top: 1rem;">
              <button
                class="btn btn-secondary btn-sm"
                type="button"
                :disabled="aiLoading"
                @click="checkAiFit"
              >
                {{ aiLoading ? 'AI đang phân tích...' : 'Xem AI đánh giá độ phù hợp' }}
              </button>
            </div>

            <AlertMessage v-if="aiError" :message="aiError" style="margin-top: 1rem;" />
            <Transition name="panel-reveal">
            <AiMatchSummary v-if="aiResult" :result="aiResult" />
          </Transition>
          </template>
        </template>
      </div>

      <!-- Description Card -->
      <div class="card" style="border-radius: 20px; padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="font-size: 1.35rem; margin-bottom: 1rem; font-weight: 600;">Mô tả công việc</h2>
        <div style="white-space: pre-line; line-height: 1.7; color: #1d1d1f; font-size: 1rem;">
          {{ job.description }}
        </div>
      </div>

      <!-- Requirements Skills Card -->
      <div class="card" style="border-radius: 20px; padding: 2rem; margin-bottom: 1.5rem;">
        <h2 style="font-size: 1.35rem; margin-bottom: 1rem; font-weight: 600;">Kỹ năng yêu cầu</h2>
        <div v-if="sortedSkills.length" class="chips" style="gap: 0.5rem;">
          <span
            v-for="skill in sortedSkills"
            :key="skill.id"
            class="badge"
            :class="skill.pivot?.importance === 3 ? 'badge-blue' : ''"
            style="font-size: 0.9rem; padding: 0.35rem 0.85rem;"
          >
            <strong>{{ skill.name }}</strong>
            <span style="opacity: 0.75; font-size: 0.825rem; margin-left: 0.25rem;">(Mức: {{ IMPORTANCE[skill.pivot?.importance] ?? 'Trung bình' }})</span>
          </span>
        </div>
        <p v-else class="muted">Tin tuyển dụng chưa nêu chi tiết kỹ năng yêu cầu.</p>
      </div>

      <!-- Company Card -->
      <div v-if="job.company" class="card" style="border-radius: 20px; padding: 2rem;">
        <h2 style="font-size: 1.35rem; margin-bottom: 0.75rem; font-weight: 600;">Về công ty</h2>
        <h3 style="font-size: 1.15rem; font-weight: 600; color: #1d1d1f; margin-bottom: 0.35rem;">
          {{ job.company.name }}
        </h3>
        <p v-if="job.company.address" class="muted" style="margin-bottom: 0.35rem;">
          Địa chỉ: {{ job.company.address }}
        </p>
        <p v-if="website" style="margin-bottom: 0.85rem;">
          Website:
          <a :href="website" target="_blank" rel="noopener noreferrer" style="color: #0071e3;">
            {{ website }} ↗
          </a>
        </p>
        <p v-if="job.company.description" style="white-space: pre-line; color: #515154; margin-bottom: 0; line-height: 1.65;">
          {{ job.company.description }}
        </p>
      </div>
    </template>
  </div>
</template>
