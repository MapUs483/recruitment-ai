<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { deleteJobApi, getCompanyApi, getMyJobsApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import ConfirmModal from '../components/ConfirmModal.vue'

const route = useRoute()

const jobs = ref([])
const hasCompany = ref(true)
const loading = ref(true)
const errorMessage = ref('')
const successMessage = ref('')
const deletingId = ref(null)
const jobToDelete = ref(null)

// Thông báo sau khi lưu ở form đăng/sửa tin (truyền qua query ?saved=...)
const savedMessage = computed(() => {
  if (route.query.saved === 'created') return 'Đăng tin tuyển dụng mới thành công.'
  if (route.query.saved === 'updated') return 'Cập nhật tin tuyển dụng thành công.'
  return ''
})

function formatDate(value) {
  return value ? new Date(value).toLocaleDateString('vi-VN') : ''
}

onMounted(async () => {
  try {
    const [companyData, jobsData] = await Promise.all([getCompanyApi(), getMyJobsApi()])
    hasCompany.value = !!companyData.company
    jobs.value = jobsData
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
})

function promptRemove(job) {
  jobToDelete.value = job
}

async function confirmRemove() {
  if (!jobToDelete.value) return
  const job = jobToDelete.value

  deletingId.value = job.id
  errorMessage.value = ''
  successMessage.value = ''
  try {
    await deleteJobApi(job.id)
    jobs.value = jobs.value.filter((item) => item.id !== job.id)
    successMessage.value = 'Đã xóa tin tuyển dụng thành công.'
    jobToDelete.value = null
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    deletingId.value = null
  }
}
</script>

<template>
  <div>
    <div class="list-row" style="margin-bottom: 1.5rem; align-items: center;">
      <div>
        <h1 style="margin: 0 0 0.25rem;">Tin tuyển dụng của tôi</h1>
        <p class="muted">Quản lý các vị trí đang tuyển, xem hồ sơ ứng viên và chạy so khớp AI</p>
      </div>
      <router-link v-if="hasCompany" class="btn" :to="{ name: 'recruiter-job-create' }">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <line x1="12" y1="5" x2="12" y2="19"></line>
          <line x1="5" y1="12" x2="19" y2="12"></line>
        </svg>
        Đăng tin mới
      </router-link>
    </div>

    <AlertMessage v-if="!loading && !hasCompany" type="info" message="Bạn cần hoàn thiện thông tin công ty trước khi thực hiện đăng tin tuyển dụng." />
    <p v-if="!loading && !hasCompany">
      <router-link class="btn" :to="{ name: 'recruiter-company' }">Cập nhật thông tin công ty ngay</router-link>
    </p>

    <AlertMessage type="success" :message="savedMessage" />
    <AlertMessage type="success" :message="successMessage" />
    <AlertMessage :message="errorMessage" />

    <LoadingState v-if="loading" />

    <div v-else-if="hasCompany && jobs.length === 0 && !errorMessage" class="card empty" style="border-radius: 16px;">
      <div style="width: 56px; height: 56px; margin: 0 auto 1rem; border-radius: 50%; background: #eef2ff; color: var(--primary); display: flex; align-items: center; justify-content: center;">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect>
          <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
        </svg>
      </div>
      <p style="font-weight: 600; margin-bottom: 0.35rem;">Công ty chưa có tin tuyển dụng nào</p>
      <p class="muted" style="margin-bottom: 1.25rem;">Hãy đăng tin đầu tiên để tìm kiếm các ứng viên tài năng.</p>
      <router-link class="btn" :to="{ name: 'recruiter-job-create' }">Đăng tin tuyển dụng ngay →</router-link>
    </div>

    <div v-else v-auto-animate class="grid" style="grid-template-columns: 1fr; gap: 1rem;">
      <div
        v-for="job in jobs"
        :key="job.id"
        class="card"
        style="padding: 1.5rem; border-radius: 14px;"
      >
        <div class="list-row" style="margin-bottom: 0.75rem;">
          <div>
            <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 0.35rem;">
              <h2 class="job-title" style="margin: 0; font-size: 1.25rem;">{{ job.title }}</h2>
              <span v-if="job.status === 'open'" class="badge badge-green">● Đang mở</span>
              <span v-else class="badge">● Đã đóng</span>
              <span v-if="job.is_hidden" class="badge badge-red">Bị quản trị viên ẩn</span>
              <span
                v-if="(job.submitted_applications_count ?? 0) > 0"
                class="badge badge-yellow mono"
              >
                {{ job.submitted_applications_count }} chờ duyệt
              </span>
              <span
                v-if="job.applications_count !== undefined && job.applications_count !== null"
                class="badge badge-blue mono"
              >
                {{ job.applications_count }} tổng hồ sơ
              </span>
            </div>

            <div class="job-meta" style="margin-bottom: 0.5rem;">
              <span v-if="job.location">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                {{ job.location }}
              </span>
              <span v-if="job.salary" style="color: #059669; font-weight: 600;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"></rect><circle cx="12" cy="12" r="2"></circle><path d="M6 12h.01M18 12h.01"></path></svg>
                {{ job.salary }}
              </span>
              <span>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                Đăng ngày {{ formatDate(job.created_at) }}
              </span>
            </div>
          </div>

          <div class="actions">
            <router-link class="btn btn-secondary btn-sm" :to="{ name: 'job-detail', params: { id: job.id } }">
              Xem
            </router-link>
            <router-link class="btn btn-sm" :to="{ name: 'job-applications', params: { id: job.id } }">
              Ứng viên
            </router-link>
            <router-link class="btn btn-secondary btn-sm" :to="{ name: 'recruiter-matching', query: { job_id: job.id } }">
              Matching AI
            </router-link>
            <router-link class="btn btn-secondary btn-sm" :to="{ name: 'recruiter-job-edit', params: { id: job.id } }">
              Sửa
            </router-link>
            <button
              class="btn btn-danger btn-sm"
              type="button"
              :disabled="deletingId === job.id"
              @click="promptRemove(job)"
            >
              {{ deletingId === job.id ? 'Đang xóa...' : 'Xóa' }}
            </button>
          </div>
        </div>

        <div class="chips" style="border-top: 1px solid var(--border); padding-top: 0.85rem;">
          <span v-for="skill in job.skills" :key="skill.id" class="badge badge-blue">
            {{ skill.name }}
          </span>
        </div>
      </div>
    </div>

    <!-- Modern Accessible Confirm Modal -->
    <ConfirmModal
      :show="!!jobToDelete"
      title="Xác nhận xóa tin tuyển dụng"
      :message="`Bạn có chắc chắn muốn xóa tin '${jobToDelete?.title}' không? Thao tác này sẽ xóa vĩnh viễn và không thể khôi phục.`"
      confirm-text="Xóa vĩnh viễn"
      cancel-text="Hủy bỏ"
      :danger="true"
      :loading="!!deletingId"
      @confirm="confirmRemove"
      @cancel="jobToDelete = null"
    />
  </div>
</template>
