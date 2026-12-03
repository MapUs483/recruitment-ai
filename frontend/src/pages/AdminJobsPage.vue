<script setup>
import { onMounted, reactive, ref } from 'vue'
import { deleteAdminJobApi, getAdminJobsApi, setAdminJobHiddenApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { formatDate } from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import PaginationBar from '../components/PaginationBar.vue'
import ConfirmModal from '../components/ConfirmModal.vue'

const jobs = ref([])
const meta = reactive({ current_page: 1, last_page: 1, total: 0 })
const filters = reactive({ search: '', status: '', hidden: '' })
const loading = ref(true)
const errorMessage = ref('')
const successMessage = ref('')
const workingId = ref(null)
const confirmAction = ref(null) // { type: 'toggle' | 'delete', job: Object } | null
let requestSeq = 0

async function load(page = 1) {
  const seq = ++requestSeq
  loading.value = true
  errorMessage.value = ''

  const params = { page, per_page: 15 }
  if (filters.search.trim()) params.search = filters.search.trim()
  if (filters.status) params.status = filters.status
  if (filters.hidden !== '') params.hidden = filters.hidden // '1' hoặc '0'

  try {
    const data = await getAdminJobsApi(params)
    if (seq !== requestSeq) return

    if (data.data.length === 0 && data.current_page > 1) {
      return load(data.last_page || 1)
    }

    jobs.value = data.data
    meta.current_page = data.current_page
    meta.last_page = data.last_page
    meta.total = data.total
  } catch (e) {
    if (seq !== requestSeq) return
    jobs.value = []
    errorMessage.value = parseApiError(e).message
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function promptToggle(job) {
  confirmAction.value = { type: 'toggle', job }
}

function promptDelete(job) {
  confirmAction.value = { type: 'delete', job }
}

async function handleConfirm() {
  if (!confirmAction.value) return
  const { type, job } = confirmAction.value

  if (type === 'toggle') {
    const hide = !job.is_hidden
    workingId.value = job.id
    errorMessage.value = ''
    successMessage.value = ''

    try {
      const data = await setAdminJobHiddenApi(job.id, hide)
      job.is_hidden = data.job.is_hidden
      successMessage.value = data.message
      confirmAction.value = null
    } catch (e) {
      errorMessage.value = parseApiError(e).message
    } finally {
      workingId.value = null
    }
  } else if (type === 'delete') {
    workingId.value = job.id
    errorMessage.value = ''
    successMessage.value = ''

    try {
      const data = await deleteAdminJobApi(job.id)
      successMessage.value = data.message
      confirmAction.value = null
      await load(meta.current_page)
    } catch (e) {
      errorMessage.value = parseApiError(e).message
    } finally {
      workingId.value = null
    }
  }
}

onMounted(() => load(1))
</script>

<template>
  <div>
    <div style="margin-bottom: 1.5rem;">
      <h1 style="margin: 0 0 0.25rem;">Quản lý tin tuyển dụng</h1>
      <p class="muted">Kiểm duyệt, ẩn hoặc xóa các tin tuyển dụng không phù hợp trên hệ thống</p>
    </div>

    <!-- Filter Form -->
    <form class="card filter-flex" style="border-radius: 14px; padding: 1.25rem; margin-bottom: 1.5rem;" @submit.prevent="load(1)">
      <div class="form-group" style="flex: 2 1 240px;">
        <label for="search">Tìm theo tiêu đề hoặc công ty</label>
        <input id="search" v-model="filters.search" type="text" placeholder="Nhập tiêu đề tin hoặc tên công ty..." />
      </div>

      <div class="form-group">
        <label for="status">Trạng thái tuyển</label>
        <select id="status" v-model="filters.status" @change="load(1)">
          <option value="">Tất cả</option>
          <option value="open">Đang mở</option>
          <option value="closed">Đã đóng</option>
        </select>
      </div>

      <div class="form-group">
        <label for="hidden">Trạng thái hiển thị</label>
        <select id="hidden" v-model="filters.hidden" @change="load(1)">
          <option value="">Tất cả</option>
          <option value="0">Đang hiển thị</option>
          <option value="1">Đang bị ẩn</option>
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
        <span class="muted" style="font-weight: 500;">Tổng số: <strong style="color: var(--text);">{{ meta.total }}</strong> tin tuyển dụng</span>
      </div>

      <div v-if="jobs.length === 0 && !errorMessage" class="card empty" style="border-radius: 16px;">
        Không tìm thấy tin tuyển dụng nào phù hợp.
      </div>

      <div v-else-if="jobs.length" class="card table-wrap" style="border-radius: 14px; padding: 0;">
        <table class="table">
          <thead>
            <tr>
              <th>Tiêu đề tin</th>
              <th>Công ty</th>
              <th>Trạng thái</th>
              <th>Số đơn</th>
              <th>Ngày đăng</th>
              <th style="text-align: right;">Thao tác</th>
            </tr>
          </thead>
          <tbody v-auto-animate>
            <tr v-for="job in jobs" :key="job.id">
              <td style="font-weight: 600; color: #0f172a;">{{ job.title }}</td>
              <td style="color: var(--primary); font-weight: 500;">{{ job.company?.name }}</td>
              <td>
                <span v-if="job.status === 'open'" class="badge badge-green">Đang mở</span>
                <span v-else class="badge">Đã đóng</span>
                <span v-if="job.is_hidden" class="badge badge-red" style="margin-left: 0.35rem;">Bị ẩn</span>
              </td>
              <td><span class="badge">{{ job.applications_count }}</span></td>
              <td>{{ formatDate(job.created_at) }}</td>
              <td style="text-align: right;">
                <div class="actions" style="justify-content: flex-end;">
                  <button
                    class="btn btn-secondary btn-sm"
                    type="button"
                    :disabled="workingId === job.id"
                    @click="promptToggle(job)"
                  >
                    {{ job.is_hidden ? 'Hiện lại' : 'Ẩn tin' }}
                  </button>
                  <button
                    class="btn btn-danger btn-sm"
                    type="button"
                    :disabled="workingId === job.id"
                    @click="promptDelete(job)"
                  >
                    Xóa
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <PaginationBar :page="meta.current_page" :last-page="meta.last_page" @change="load" />
    </template>

    <!-- Confirm Modal for Job Hide/Delete -->
    <ConfirmModal
      :show="!!confirmAction"
      :title="confirmAction?.type === 'delete' ? 'Xác nhận xóa hẳn tin tuyển dụng' : confirmAction?.job?.is_hidden ? 'Hiện lại tin tuyển dụng' : 'Ẩn tin tuyển dụng'"
      :message="confirmAction?.type === 'delete' ? `Bạn có chắc muốn xóa hẳn tin '${confirmAction?.job?.title}' cùng ${confirmAction?.job?.applications_count} đơn ứng tuyển? Thao tác không thể hoàn tác.` : confirmAction?.job?.is_hidden ? `Hiện lại tin '${confirmAction?.job?.title}' để ứng viên nhìn thấy?` : `Ẩn tin '${confirmAction?.job?.title}'? Ứng viên sẽ không còn thấy và không thể ứng tuyển.`"
      :confirm-text="confirmAction?.type === 'delete' ? 'Xóa vĩnh viễn' : confirmAction?.job?.is_hidden ? 'Hiện tin' : 'Ẩn tin ngay'"
      cancel-text="Hủy bỏ"
      :danger="confirmAction?.type === 'delete' || !confirmAction?.job?.is_hidden"
      :loading="!!workingId"
      @confirm="handleConfirm"
      @cancel="confirmAction = null"
    />
  </div>
</template>
