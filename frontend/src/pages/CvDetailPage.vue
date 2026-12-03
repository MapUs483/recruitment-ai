<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { deleteCvApi, deleteCvImageApi, getCvApi, getCvFileBlobApi, getCvImageBlobApi, parseCvApi, uploadCvImageApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { parseStatusInfo } from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import ConfirmModal from '../components/ConfirmModal.vue'

const route = useRoute()
const router = useRouter()

const cv = ref(null)
const loading = ref(true)
const deleting = ref(false)
const parsing = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const unmatched = ref([])
const cvImageUrl = ref('')
const uploadedFileImageUrl = ref('')
const imageUpdating = ref(false)
const imageInputRef = ref(null)

const confirmAction = ref(null) // 'reparse' | 'delete' | null

function setCvImageUrl(nextUrl) {
  if (cvImageUrl.value) {
    URL.revokeObjectURL(cvImageUrl.value)
  }
  cvImageUrl.value = nextUrl
}

function setUploadedFileImageUrl(nextUrl) {
  if (uploadedFileImageUrl.value) {
    URL.revokeObjectURL(uploadedFileImageUrl.value)
  }
  uploadedFileImageUrl.value = nextUrl
}

async function loadCvImage() {
  if (!cv.value?.has_image) {
    setCvImageUrl('')
    return
  }
  try {
    const blob = await getCvImageBlobApi(cv.value.id)
    setCvImageUrl(URL.createObjectURL(blob))
  } catch {
    setCvImageUrl('')
  }
}

async function loadUploadedFileImage() {
  if (!cv.value?.uploaded_file_is_image) {
    setUploadedFileImageUrl('')
    return
  }
  try {
    const blob = await getCvFileBlobApi(cv.value.id)
    setUploadedFileImageUrl(URL.createObjectURL(blob))
  } catch {
    setUploadedFileImageUrl('')
  }
}

onBeforeUnmount(() => {
  setCvImageUrl('')
  setUploadedFileImageUrl('')
})

const hasStructured = computed(
  () => !!cv.value && (cv.value.skills.length || cv.value.experiences.length || cv.value.educations.length),
)
const parseInfo = computed(() => parseStatusInfo(cv.value?.parse_status))

onMounted(async () => {
  try {
    cv.value = await getCvApi(route.params.id)
    await Promise.all([loadCvImage(), loadUploadedFileImage()])
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
})

function promptReparse() {
  if (cv.value.parse_status === 'success') {
    confirmAction.value = 'reparse'
  } else {
    executeParse()
  }
}

async function executeParse() {
  confirmAction.value = null
  parsing.value = true
  errorMessage.value = ''
  successMessage.value = ''
  unmatched.value = []

  try {
    const data = await parseCvApi(cv.value.id)
    cv.value = data.cv
    unmatched.value = data.unmatched_skills ?? []
    successMessage.value = data.message
  } catch (e) {
    const err = parseApiError(e)
    errorMessage.value = err.message

    // Server đã ghi trạng thái "thất bại" cho các lỗi xử lý; phản ánh ngay trên giao diện.
    if ([422, 500, 502, 503].includes(err.status)) {
      cv.value.parse_status = 'failed'
    }
  } finally {
    parsing.value = false
  }
}

function promptDelete() {
  confirmAction.value = 'delete'
}

async function executeDelete() {
  deleting.value = true
  errorMessage.value = ''
  try {
    await deleteCvApi(cv.value.id)
    confirmAction.value = null
    router.push({ name: 'cvs' })
  } catch (e) {
    errorMessage.value = parseApiError(e).message
    deleting.value = false
    confirmAction.value = null
  }
}

async function onQuickImageSelected(event) {
  const file = event.target.files?.[0]
  if (!file || !cv.value) return

  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
    errorMessage.value = 'Chỉ hỗ trợ ảnh định dạng JPG, PNG hoặc WebP.'
    if (imageInputRef.value) imageInputRef.value.value = ''
    return
  }
  if (file.size > 2 * 1024 * 1024) {
    errorMessage.value = 'Kích thước ảnh không được vượt quá 2 MB.'
    if (imageInputRef.value) imageInputRef.value.value = ''
    return
  }

  imageUpdating.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const fd = new FormData()
    fd.append('image', file)
    const data = await uploadCvImageApi(cv.value.id, fd)
    cv.value = data.cv
    await loadCvImage()
    successMessage.value = data.message || 'Cập nhật ảnh CV thành công.'
  } catch (e) {
    const err = parseApiError(e)
    errorMessage.value = err.fields?.image || err.message
  } finally {
    imageUpdating.value = false
    if (imageInputRef.value) imageInputRef.value.value = ''
  }
}

async function removeCvImage() {
  if (!cv.value) return
  imageUpdating.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const data = await deleteCvImageApi(cv.value.id)
    cv.value = data.cv
    setCvImageUrl('')
    successMessage.value = data.message || 'Đã xóa ảnh CV.'
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    imageUpdating.value = false
  }
}
</script>

<template>
  <div style="max-width: 860px; margin: 0 auto;">
    <div style="margin-bottom: 1.25rem;">
      <router-link to="/cvs" style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 600;">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
        Quay lại danh sách CV
      </router-link>
    </div>

    <AlertMessage :message="errorMessage" />
    <AlertMessage type="success" :message="successMessage" />
    <LoadingState v-if="loading" />

    <template v-else-if="cv">
      <!-- CV Top Header -->
      <div class="card" style="padding: 2rem; border-radius: 16px; margin-bottom: 1.5rem;">
        <div class="list-row" style="margin-bottom: 0.75rem; align-items: center;">
          <div style="display: flex; align-items: center; gap: 1.25rem; flex-wrap: wrap;">
            <!-- CV Portrait Image -->
            <div
              style="
                width: 84px;
                height: 84px;
                border-radius: 14px;
                overflow: hidden;
                border: 2px solid var(--border-default, var(--border));
                background: var(--bg-elevated, rgba(148, 163, 184, 0.08));
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
              "
            >
              <img
                v-if="cvImageUrl"
                :src="cvImageUrl"
                alt="Ảnh CV"
                style="width: 100%; height: 100%; object-fit: cover;"
              />
              <svg v-else width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" style="opacity: 0.45;">
                <rect x="3" y="3" width="18" height="18" rx="4"></rect>
                <circle cx="8.5" cy="8.5" r="1.5"></circle>
                <polyline points="21 15 16 10 5 21"></polyline>
              </svg>
            </div>

            <div>
              <h1 style="margin: 0 0 0.5rem; font-size: 1.75rem;">{{ cv.title }}</h1>
              <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                <span v-if="cv.is_uploaded" class="badge badge-blue">CV tải lên từ file</span>
                <span v-else class="badge badge-green">CV tạo trực tuyến</span>
              </div>
            </div>
          </div>
          <div class="actions" style="flex-wrap: wrap;">
            <input
              ref="imageInputRef"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              style="display: none;"
              @change="onQuickImageSelected"
            />
            <button
              class="btn btn-secondary btn-sm"
              type="button"
              :disabled="imageUpdating || deleting || parsing"
              @click="imageInputRef?.click()"
            >
              {{ imageUpdating ? 'Đang tải ảnh...' : cvImageUrl ? 'Đổi ảnh' : 'Cập nhật ảnh' }}
            </button>
            <button
              v-if="cvImageUrl"
              class="btn btn-secondary btn-sm"
              type="button"
              :disabled="imageUpdating || deleting || parsing"
              @click="removeCvImage"
            >
              Xóa ảnh
            </button>
            <router-link class="btn btn-secondary btn-sm" :to="{ name: 'cv-edit', params: { id: cv.id } }">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
              Chỉnh sửa
            </router-link>
            <button class="btn btn-danger btn-sm" type="button" :disabled="deleting || parsing" @click="promptDelete">
              {{ deleting ? 'Đang xóa...' : 'Xóa CV' }}
            </button>
          </div>
        </div>

        <div v-if="cv.summary" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--border-subtle);">
          <h3 style="font-size: 14px; font-weight: 500; color: var(--text-tertiary); margin-bottom: 8px;">Giới thiệu</h3>
          <p style="white-space: pre-line; margin-bottom: 0; color: var(--text-primary); line-height: 1.65;">{{ cv.summary }}</p>
        </div>
      </div>

      <!-- UC06: phân tích CV tải lên bằng AI -->
      <div v-if="cv.is_uploaded" class="card" style="border-left: 3px solid var(--accent); margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 12px;">
          <h2 style="display: flex; align-items: center; gap: 8px; margin: 0;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
            </svg>
            Phân tích CV bằng AI
          </h2>
          <div>
            Trạng thái: <span :class="parseInfo.cls">{{ parseInfo.label }}</span>
          </div>
        </div>

        <p class="muted" style="line-height: 1.6; margin-bottom: 16px;">
          Đọc nội dung file CV (PDF, DOCX hoặc ảnh JPG/PNG/WebP) và trích xuất danh sách kỹ năng, kinh nghiệm công tác và học vấn
        </p>

        <AlertMessage v-if="parsing" type="info" message="Đang phân tích file CV, việc này có thể mất vài chục giây. Vui lòng không đóng trang." />

        <button class="btn btn-sm" type="button" :disabled="parsing || deleting" @click="promptReparse">
          <svg v-if="parsing" width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
            <circle cx="12" cy="12" r="10" stroke-width="2.5" stroke-opacity="0.3" />
            <path d="M12 2a10 10 0 0 1 10 10" stroke-width="2.5" />
          </svg>
          <span>{{ parsing ? 'Đang phân tích...' : cv.parse_status === 'pending' ? 'Bắt đầu phân tích bằng AI' : 'Phân tích lại bằng AI' }}</span>
        </button>

        <AlertMessage
          v-if="unmatched.length"
          type="info"
          style="margin-top: 1rem; margin-bottom: 0;"
          :message="`AI tìm thấy nhưng chưa có trong danh mục kỹ năng của hệ thống: ${unmatched.join(', ')}. Bạn có thể chọn kỹ năng tương đương trong mục Chỉnh sửa.`"
        />
      </div>

      <!-- Ảnh CV tải lên (nếu file CV gốc là hình ảnh) -->
      <div v-if="uploadedFileImageUrl" class="card" style="border-radius: 16px; padding: 1.75rem; margin-bottom: 1.5rem;">
        <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Ảnh CV đã tải lên</h2>
        <img
          :src="uploadedFileImageUrl"
          alt="Ảnh CV đã tải lên"
          style="max-width: 100%; max-height: 620px; border-radius: 12px; border: 1px solid var(--border); object-fit: contain;"
        />
      </div>

      <AlertMessage
        v-if="cv.is_uploaded && !hasStructured"
        type="info"
        message="CV này chưa có dữ liệu có cấu trúc. Hãy bấm 'Phân tích bằng AI' ở trên hoặc bấm 'Chỉnh sửa' để nhập thủ công."
      />

      <template v-if="!cv.is_uploaded || hasStructured">
        <!-- Kỹ năng -->
        <div class="card" style="border-radius: 16px; padding: 1.75rem;">
          <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Kỹ năng chuyên môn</h2>
          <div v-if="cv.skills.length" class="chips" style="gap: 0.6rem;">
            <span v-for="skill in cv.skills" :key="skill.id" class="badge badge-blue" style="font-size: 0.9rem; padding: 0.35rem 0.85rem;">
              {{ skill.name }}
            </span>
          </div>
          <p v-else class="muted">Chưa ghi nhận kỹ năng nào.</p>
        </div>

        <!-- Kinh nghiệm làm việc -->
        <div class="card" style="border-radius: 16px; padding: 1.75rem;">
          <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Kinh nghiệm làm việc</h2>
          <p v-if="!cv.experiences.length" class="muted">Chưa có kinh nghiệm nào được lưu.</p>
          <div v-for="exp in cv.experiences" :key="exp.id" class="repeat-item" style="background: #ffffff; border-radius: 12px; margin-bottom: 0.85rem;">
            <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap;">
              <strong style="font-size: 1.05rem; color: #0f172a;">{{ exp.position }}</strong>
              <span class="badge badge-blue">{{ Number(exp.years) }} năm kinh nghiệm</span>
            </div>
            <div class="muted" style="margin: 0.2rem 0 0.5rem; font-weight: 500;">
              Tại: <strong style="color: #334155;">{{ exp.company }}</strong>
            </div>
            <p v-if="exp.description" style="white-space: pre-line; margin-bottom: 0; color: #475569; font-size: 0.925rem;">
              {{ exp.description }}
            </p>
          </div>
        </div>

        <!-- Học vấn -->
        <div class="card" style="border-radius: 16px; padding: 1.75rem;">
          <h2 style="font-size: 1.25rem; margin-bottom: 1rem;">Học vấn & Đào tạo</h2>
          <p v-if="!cv.educations.length" class="muted">Chưa có thông tin học vấn nào.</p>
          <div v-for="edu in cv.educations" :key="edu.id" class="repeat-item" style="background: #ffffff; border-radius: 12px; margin-bottom: 0.85rem;">
            <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap;">
              <strong style="font-size: 1.05rem; color: #0f172a;">{{ edu.school }}</strong>
              <span v-if="edu.start_year || edu.end_year" class="badge">
                {{ edu.start_year || '?' }} – {{ edu.end_year || '?' }}
              </span>
            </div>
            <div class="muted" style="margin-top: 0.2rem;">
              Chuyên ngành: <strong style="color: #334155;">{{ edu.major }}</strong>
              <span v-if="edu.degree"> · Bằng cấp: {{ edu.degree }}</span>
            </div>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>

<style scoped>
@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>
