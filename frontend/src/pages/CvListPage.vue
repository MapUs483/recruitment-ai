<script setup>
import { onMounted, ref } from 'vue'
import { deleteCvApi, getCvsApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import ConfirmModal from '../components/ConfirmModal.vue'

const cvs = ref([])
const loading = ref(true)
const errorMessage = ref('')
const successMessage = ref('')
const deletingId = ref(null)
const cvToDelete = ref(null)

function formatDate(value) {
  return value ? new Date(value).toLocaleDateString('vi-VN') : ''
}

async function load() {
  loading.value = true
  errorMessage.value = ''
  try {
    cvs.value = await getCvsApi()
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

function promptRemove(cv) {
  cvToDelete.value = cv
}

async function confirmRemove() {
  if (!cvToDelete.value) return
  const cv = cvToDelete.value

  deletingId.value = cv.id
  errorMessage.value = ''
  successMessage.value = ''
  try {
    await deleteCvApi(cv.id)
    cvs.value = cvs.value.filter((item) => item.id !== cv.id)
    successMessage.value = 'Đã xóa CV thành công.'
    cvToDelete.value = null
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    deletingId.value = null
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="actions" style="justify-content: space-between; margin-bottom: 1.5rem; flex-wrap: wrap;">
      <div>
        <h1 style="margin: 0 0 0.25rem;">CV của tôi</h1>
        <p class="muted">Quản lý các hồ sơ cá nhân dùng để ứng tuyển việc làm</p>
      </div>
      <div class="actions">
        <router-link class="btn" to="/cvs/create">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <line x1="12" y1="5" x2="12" y2="19"></line>
            <line x1="5" y1="12" x2="19" y2="12"></line>
          </svg>
          Tạo CV trực tuyến
        </router-link>
        <router-link class="btn btn-secondary" to="/cvs/upload">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
            <polyline points="17 8 12 3 7 8"></polyline>
            <line x1="12" y1="3" x2="12" y2="15"></line>
          </svg>
          Tải file lên
        </router-link>
      </div>
    </div>

    <AlertMessage :message="errorMessage" />
    <AlertMessage type="success" :message="successMessage" />

    <LoadingState v-if="loading" />

    <div v-else-if="cvs.length === 0 && !errorMessage" class="card empty" style="border-radius: 16px;">
      <div style="width: 56px; height: 56px; margin: 0 auto 1rem; border-radius: 50%; background: #eef2ff; color: var(--primary); display: flex; align-items: center; justify-content: center;">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
          <polyline points="14 2 14 8 20 8"></polyline>
        </svg>
      </div>
      <p style="font-weight: 600; margin-bottom: 0.35rem;">Bạn chưa có hồ sơ CV nào</p>
      <p class="muted" style="margin-bottom: 1.25rem;">Hãy tạo CV trực tuyến hoặc tải lên file CV để bắt đầu ứng tuyển ngay.</p>
      <div class="actions" style="justify-content: center;">
        <router-link class="btn" to="/cvs/create">Tạo CV trực tuyến</router-link>
        <router-link class="btn btn-secondary" to="/cvs/upload">Tải file CV</router-link>
      </div>
    </div>

    <div v-else v-auto-animate class="grid" style="grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr));">
      <div
        v-for="cv in cvs"
        :key="cv.id"
        class="card cv-card"
        style="display: flex; flex-direction: column; justify-content: space-between; border-radius: 14px;"
      >
        <div>
          <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 0.5rem; margin-bottom: 0.5rem;">
            <h2 style="font-size: 1.2rem; margin: 0; line-height: 1.3;">
              <router-link :to="`/cvs/${cv.id}`" style="color: #0f172a;">
                {{ cv.title }}
              </router-link>
            </h2>
            <span v-if="cv.is_uploaded" class="badge badge-blue">File</span>
            <span v-else class="badge badge-green">Online</span>
          </div>

          <p class="muted" style="font-size: 0.85rem; margin-bottom: 0.85rem;">
            Tạo ngày {{ formatDate(cv.created_at) }}
          </p>

          <div style="display: flex; gap: 0.4rem; flex-wrap: wrap; margin-bottom: 1.25rem;">
            <span v-if="!cv.is_uploaded" class="badge">
              {{ cv.skills_count }} kỹ năng
            </span>
          </div>
        </div>

        <div class="actions" style="border-top: 1px solid var(--border); padding-top: 1rem;">
          <router-link class="btn btn-secondary btn-sm" :to="`/cvs/${cv.id}`">
            Xem chi tiết
          </router-link>
          <button
            class="btn btn-danger btn-sm"
            type="button"
            :disabled="deletingId === cv.id"
            @click="promptRemove(cv)"
          >
            {{ deletingId === cv.id ? 'Đang xóa...' : 'Xóa' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Confirm Modal -->
    <ConfirmModal
      :show="!!cvToDelete"
      title="Xác nhận xóa hồ sơ CV"
      :message="`Bạn có chắc chắn muốn xóa CV '${cvToDelete?.title}' không? Thao tác này sẽ xóa toàn bộ dữ liệu kinh nghiệm và kỹ năng liên quan.`"
      confirm-text="Xóa hồ sơ"
      cancel-text="Hủy bỏ"
      :danger="true"
      :loading="!!deletingId"
      @confirm="confirmRemove"
      @cancel="cvToDelete = null"
    />
  </div>
</template>
