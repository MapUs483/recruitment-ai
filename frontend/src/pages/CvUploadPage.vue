<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { useRouter } from 'vue-router'
import { uploadCvApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'

const router = useRouter()

const MAX_SIZE = 5 * 1024 * 1024
const ALLOWED_EXTS = ['pdf', 'docx', 'jpg', 'jpeg', 'png', 'webp']
const IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'webp']

const file = ref(null)
const previewUrl = ref('')
const title = ref('')
const uploading = ref(false)
const error = ref({ message: '', fields: {} })

function setPreview(url) {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = url
}

onBeforeUnmount(() => {
  setPreview('')
})

function onFileChange(event) {
  error.value = { message: '', fields: {} }
  const selected = event.target.files?.[0] ?? null
  setPreview('')

  if (selected) {
    const ext = selected.name.split('.').pop().toLowerCase()
    if (!ALLOWED_EXTS.includes(ext)) {
      error.value = { message: 'Chỉ chấp nhận file định dạng PDF, DOCX hoặc ảnh JPG, PNG, WebP.', fields: {} }
      event.target.value = ''
      file.value = null
      return
    }
    if (selected.size > MAX_SIZE) {
      error.value = { message: 'File CV không được vượt quá dung lượng 5 MB.', fields: {} }
      event.target.value = ''
      file.value = null
      return
    }
    if (IMAGE_EXTS.includes(ext)) {
      setPreview(URL.createObjectURL(selected))
    }
  }
  file.value = selected
}

async function submit() {
  if (!file.value) {
    error.value = { message: 'Vui lòng chọn file CV cần tải lên.', fields: {} }
    return
  }

  uploading.value = true
  error.value = { message: '', fields: {} }

  const formData = new FormData()
  formData.append('file', file.value)
  if (title.value.trim()) formData.append('title', title.value.trim())

  try {
    const data = await uploadCvApi(formData)
    router.push({ name: 'cv-detail', params: { id: data.cv.id } })
  } catch (e) {
    const parsed = parseApiError(e)
    // Hiển thị lỗi của trường file ngay trong thông báo chung.
    if (parsed.fields.file) parsed.message = parsed.fields.file
    error.value = parsed
  } finally {
    uploading.value = false
  }
}
</script>

<template>
  <div class="narrow" style="margin: 2rem auto; max-width: 580px;">
    <div style="margin-bottom: 1.5rem;">
      <h1>Tải lên file CV</h1>
      <p class="muted">Tải lên CV để trích xuất kỹ năng, kinh nghiệm và học vấn tự động</p>
    </div>

    <div class="card">
      <AlertMessage :message="error.message" />

      <form @submit.prevent="submit" novalidate>
        <div class="form-group">
          <label for="file">Chọn file CV (PDF, DOCX hoặc ảnh JPG/PNG/WebP)</label>
          <div style="border: 1px dashed var(--border-default); border-radius: 8px; padding: 24px 16px; text-align: center; background: var(--bg-subtle); transition: border-color 150ms cubic-bezier(0.22, 1, 0.36, 1);">
            <div style="width: 40px; height: 40px; margin: 0 auto 12px; border-radius: 8px; background: var(--bg-surface); border: 1px solid var(--border-default); color: var(--text-secondary); display: flex; align-items: center; justify-content: center;">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                <polyline points="17 8 12 3 7 8" />
                <line x1="12" y1="3" x2="12" y2="15" />
              </svg>
            </div>
            <input
              id="file"
              type="file"
              accept=".pdf,.docx,.jpg,.jpeg,.png,.webp"
              style="margin-bottom: 0.5rem;"
              @change="onFileChange"
            />
            <div class="hint" style="margin-top: 0.25rem;">
              Dung lượng tối đa 5 MB · Hỗ trợ .pdf, .docx, .jpg, .png, .webp
            </div>
            <div v-if="previewUrl" style="margin-top: 1rem;">
              <img
                :src="previewUrl"
                alt="Xem trước ảnh CV"
                style="max-width: 100%; max-height: 300px; border-radius: 10px; border: 1px solid var(--border); object-fit: contain;"
              />
            </div>
          </div>
        </div>

        <div class="form-group">
          <label for="title">Tiêu đề hồ sơ (không bắt buộc)</label>
          <input
            id="title"
            v-model="title"
            type="text"
            placeholder="Mặc định lấy theo tên file bạn chọn"
            :class="{ invalid: error.fields.title }"
          />
          <div v-if="error.fields.title" class="field-error">{{ error.fields.title }}</div>
        </div>

        <div class="actions" style="margin-top: 1.5rem; justify-content: flex-end;">
          <router-link class="btn btn-secondary" to="/cvs">Hủy bỏ</router-link>
          <button class="btn" type="submit" :disabled="uploading" style="padding: 0.7rem 1.75rem;">
            <svg v-if="uploading" width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
              <circle cx="12" cy="12" r="10" stroke-width="3" stroke-opacity="0.3"></circle>
              <path d="M12 2a10 10 0 0 1 10 10" stroke-width="3"></path>
            </svg>
            <span>{{ uploading ? 'Đang tải lên...' : 'Tải lên & Lưu hồ sơ' }}</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>
