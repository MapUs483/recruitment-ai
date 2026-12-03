<script setup>
import { onMounted, reactive, ref } from 'vue'
import { getAdminUsersApi, updateAdminUserApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { ROLE_LABEL, formatDate, userStatusInfo } from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import PaginationBar from '../components/PaginationBar.vue'
import ConfirmModal from '../components/ConfirmModal.vue'

const users = ref([])
const meta = reactive({ current_page: 1, last_page: 1, total: 0 })
const filters = reactive({ search: '', role: '', status: '' })
const loading = ref(true)
const errorMessage = ref('')
const successMessage = ref('')
const updatingId = ref(null)
const userToToggle = ref(null)
let requestSeq = 0 // bỏ qua phản hồi cũ khi đổi bộ lọc liên tiếp

async function load(page = 1) {
  const seq = ++requestSeq
  loading.value = true
  errorMessage.value = ''

  const params = { page, per_page: 15 }
  if (filters.search.trim()) params.search = filters.search.trim()
  if (filters.role) params.role = filters.role
  if (filters.status) params.status = filters.status

  try {
    const data = await getAdminUsersApi(params)
    if (seq !== requestSeq) return

    // Trang hiện tại vừa hết dữ liệu (ví dụ sau khi đổi bộ lọc): lùi về trang cuối.
    if (data.data.length === 0 && data.current_page > 1) {
      return load(data.last_page || 1)
    }

    users.value = data.data
    meta.current_page = data.current_page
    meta.last_page = data.last_page
    meta.total = data.total
  } catch (e) {
    if (seq !== requestSeq) return
    users.value = []
    errorMessage.value = parseApiError(e).message
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function promptToggle(user) {
  userToToggle.value = user
}

async function confirmToggle() {
  if (!userToToggle.value) return
  const user = userToToggle.value
  const next = user.status === 'locked' ? 'active' : 'locked'

  updatingId.value = user.id
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const data = await updateAdminUserApi(user.id, next)
    user.status = data.user.status
    successMessage.value = data.message
    userToToggle.value = null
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
      <h1 style="margin: 0 0 0.25rem;">Quản lý tài khoản người dùng</h1>
      <p class="muted">Xem danh sách, tìm kiếm và phân quyền hoặc khóa tài khoản vi phạm</p>
    </div>

    <!-- Filter Form -->
    <form class="card filter-flex" style="border-radius: 14px; padding: 1.25rem; margin-bottom: 1.5rem;" @submit.prevent="load(1)">
      <div class="form-group" style="flex: 2 1 240px;">
        <label for="search">Tìm theo họ tên hoặc email</label>
        <input id="search" v-model="filters.search" type="text" placeholder="Nhập tên hoặc địa chỉ email..." />
      </div>

      <div class="form-group">
        <label for="role">Vai trò</label>
        <select id="role" v-model="filters.role" @change="load(1)">
          <option value="">Tất cả vai trò</option>
          <option value="candidate">Ứng viên</option>
          <option value="recruiter">Nhà tuyển dụng</option>
          <option value="admin">Quản trị viên</option>
        </select>
      </div>

      <div class="form-group">
        <label for="status">Trạng thái tài khoản</label>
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
        <span class="muted" style="font-weight: 500;">Tổng số: <strong style="color: var(--text);">{{ meta.total }}</strong> tài khoản</span>
      </div>

      <div v-if="users.length === 0 && !errorMessage" class="card empty" style="border-radius: 16px;">
        Không tìm thấy tài khoản người dùng nào phù hợp với bộ lọc.
      </div>

      <div v-else-if="users.length" class="card table-wrap" style="border-radius: 14px; padding: 0;">
        <table class="table">
          <thead>
            <tr>
              <th>Họ tên</th>
              <th>Địa chỉ Email</th>
              <th>Vai trò</th>
              <th>Trạng thái</th>
              <th>Ngày tạo</th>
              <th style="text-align: right;">Thao tác</th>
            </tr>
          </thead>
          <tbody v-auto-animate>
            <tr v-for="user in users" :key="user.id">
              <td style="font-weight: 600; color: #0f172a;">{{ user.name }}</td>
              <td>{{ user.email }}</td>
              <td>
                <span class="badge" :class="user.role === 'admin' ? 'badge-purple' : user.role === 'recruiter' ? 'badge-blue' : 'badge-green'">
                  {{ ROLE_LABEL[user.role] ?? user.role }}
                </span>
              </td>
              <td>
                <span :class="userStatusInfo(user.status).cls">
                  {{ userStatusInfo(user.status).label }}
                </span>
              </td>
              <td>{{ formatDate(user.created_at) }}</td>
              <td style="text-align: right;">
                <span v-if="user.role === 'admin'" class="muted" style="font-size: 0.85rem;">Không áp dụng</span>
                <button
                  v-else
                  class="btn btn-sm"
                  :class="user.status === 'locked' ? '' : 'btn-danger'"
                  type="button"
                  :disabled="updatingId === user.id"
                  @click="promptToggle(user)"
                >
                  {{ updatingId === user.id ? 'Đang xử lý...' : user.status === 'locked' ? 'Mở khóa' : 'Khóa tài khoản' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <PaginationBar :page="meta.current_page" :last-page="meta.last_page" @change="load" />
    </template>

    <!-- Confirm Modal for Account Lock/Unlock -->
    <ConfirmModal
      :show="!!userToToggle"
      :title="userToToggle?.status === 'locked' ? 'Mở khóa tài khoản' : 'Khóa tài khoản người dùng'"
      :message="`Bạn có chắc chắn muốn ${userToToggle?.status === 'locked' ? 'mở khóa' : 'khóa'} tài khoản '${userToToggle?.email}' không?`"
      :confirm-text="userToToggle?.status === 'locked' ? 'Mở khóa ngay' : 'Khóa tài khoản'"
      cancel-text="Hủy bỏ"
      :danger="userToToggle?.status !== 'locked'"
      :loading="!!updatingId"
      @confirm="confirmToggle"
      @cancel="userToToggle = null"
    />
  </div>
</template>
