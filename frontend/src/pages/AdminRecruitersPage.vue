<script setup>
import { onMounted, reactive, ref } from 'vue'
import { getAdminRecruitersApi, updateAdminRecruiterApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { formatDate, userStatusInfo } from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import PaginationBar from '../components/PaginationBar.vue'
import ConfirmModal from '../components/ConfirmModal.vue'

const recruiters = ref([])
const meta = reactive({ current_page: 1, last_page: 1, total: 0 })
const filters = reactive({ search: '', status: '' })
const loading = ref(true)
const errorMessage = ref('')
const successMessage = ref('')
const updatingId = ref(null)
const recruiterToToggle = ref(null)
let requestSeq = 0

async function load(page = 1) {
  const seq = ++requestSeq
  loading.value = true
  errorMessage.value = ''

  const params = { page, per_page: 15 }
  if (filters.search.trim()) params.search = filters.search.trim()
  if (filters.status) params.status = filters.status

  try {
    const data = await getAdminRecruitersApi(params)
    if (seq !== requestSeq) return

    if (data.data.length === 0 && data.current_page > 1) {
      return load(data.last_page || 1)
    }

    recruiters.value = data.data
    meta.current_page = data.current_page
    meta.last_page = data.last_page
    meta.total = data.total
  } catch (e) {
    if (seq !== requestSeq) return
    recruiters.value = []
    errorMessage.value = parseApiError(e).message
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function promptToggle(recruiter) {
  recruiterToToggle.value = recruiter
}

async function confirmToggle() {
  if (!recruiterToToggle.value) return
  const recruiter = recruiterToToggle.value
  const next = recruiter.status === 'locked' ? 'active' : 'locked'

  updatingId.value = recruiter.id
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const data = await updateAdminRecruiterApi(recruiter.id, next)
    recruiter.status = data.recruiter.status
    successMessage.value = data.message
    recruiterToToggle.value = null
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    updatingId.value = null
  }
}

onMounted(() => load(1))
</script>

<template>
  <div>
    <div style="margin-bottom: 1.5rem;">
      <h1 style="margin: 0 0 0.25rem;">Quản lý Nhà tuyển dụng</h1>
      <p class="muted">Theo dõi hoạt động của các đối tác tuyển dụng và quản lý quyền truy cập</p>
    </div>

    <!-- Filter Form -->
    <form class="card filter-flex" style="border-radius: 14px; padding: 1.25rem; margin-bottom: 1.5rem;" @submit.prevent="load(1)">
      <div class="form-group" style="flex: 2 1 240px;">
        <label for="search">Tìm theo tên, email hoặc tên công ty</label>
        <input id="search" v-model="filters.search" type="text" placeholder="Nhập tên, email hoặc công ty..." />
      </div>

      <div class="form-group">
        <label for="status">Trạng thái hoạt động</label>
        <select id="status" v-model="filters.status" @change="load(1)">
          <option value="">Tất cả</option>
          <option value="active">Đang hoạt động</option>
          <option value="locked">Đang bị khóa</option>
        </select>
      </div>

      <div class="actions" style="margin-bottom: 1px;">
        <button class="btn" type="submit" :disabled="loading">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
          Tìm kiếm
        </button>
      </div>
    </form>

    <AlertMessage :message="errorMessage" />
    <AlertMessage type="success" :message="successMessage" />
    <LoadingState v-if="loading" />

    <template v-else>
      <div v-if="!errorMessage" style="margin-bottom: 0.85rem;">
        <span class="muted" style="font-weight: 500;">Tổng số: <strong style="color: var(--text);">{{ meta.total }}</strong> nhà tuyển dụng</span>
      </div>

      <div v-if="recruiters.length === 0 && !errorMessage" class="card empty" style="border-radius: 16px;">
        Không tìm thấy nhà tuyển dụng nào phù hợp với bộ lọc.
      </div>

      <div v-else-if="recruiters.length" class="card table-wrap" style="border-radius: 14px; padding: 0;">
        <table class="table">
          <thead>
            <tr>
              <th>Nhà tuyển dụng</th>
              <th>Công ty đại diện</th>
              <th>Số tin đăng</th>
              <th>Trạng thái</th>
              <th>Ngày tham gia</th>
              <th style="text-align: right;">Thao tác</th>
            </tr>
          </thead>
          <tbody v-auto-animate>
            <tr v-for="recruiter in recruiters" :key="recruiter.id">
              <td>
                <div style="font-weight: 600; color: #0f172a;">{{ recruiter.name }}</div>
                <div class="muted" style="font-size: 0.85rem;">{{ recruiter.email }}</div>
              </td>
              <td>
                <template v-if="recruiter.company">
                  <strong style="color: var(--primary);">{{ recruiter.company.name }}</strong>
                  <div v-if="recruiter.company.address" class="muted" style="font-size: 0.85rem;">{{ recruiter.company.address }}</div>
                </template>
                <span v-else class="badge" style="color: #94a3b8;">Chưa lập công ty</span>
              </td>
              <td>
                <span class="badge">{{ recruiter.jobs_count }} tin</span>
              </td>
              <td>
                <span :class="userStatusInfo(recruiter.status).cls">
                  {{ userStatusInfo(recruiter.status).label }}
                </span>
              </td>
              <td>{{ formatDate(recruiter.created_at) }}</td>
              <td style="text-align: right;">
                <button
                  class="btn btn-sm"
                  :class="recruiter.status === 'locked' ? '' : 'btn-danger'"
                  type="button"
                  :disabled="updatingId === recruiter.id"
                  @click="promptToggle(recruiter)"
                >
                  {{ updatingId === recruiter.id ? 'Đang xử lý...' : recruiter.status === 'locked' ? 'Mở khóa' : 'Khóa tài khoản' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <PaginationBar :page="meta.current_page" :last-page="meta.last_page" @change="load" />
    </template>

    <!-- Confirm Modal for Recruiter Account Lock/Unlock -->
    <ConfirmModal
      :show="!!recruiterToToggle"
      :title="recruiterToToggle?.status === 'locked' ? 'Mở khóa tài khoản nhà tuyển dụng' : 'Khóa tài khoản nhà tuyển dụng'"
      :message="`Bạn có chắc chắn muốn ${recruiterToToggle?.status === 'locked' ? 'mở khóa' : 'khóa'} tài khoản '${recruiterToToggle?.email}' không?`"
      :confirm-text="recruiterToToggle?.status === 'locked' ? 'Mở khóa ngay' : 'Khóa tài khoản'"
      cancel-text="Hủy bỏ"
      :danger="recruiterToToggle?.status !== 'locked'"
      :loading="!!updatingId"
      @confirm="confirmToggle"
      @cancel="recruiterToToggle = null"
    />
  </div>
</template>
