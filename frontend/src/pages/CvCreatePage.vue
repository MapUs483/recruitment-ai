<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  createCvApi,
  deleteCvImageApi,
  getCvApi,
  getCvImageBlobApi,
  getSkillsApi,
  updateCvApi,
  uploadCvImageApi,
} from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const route = useRoute()
const router = useRouter()

// Dùng chung cho tạo mới (/cvs/create) và chỉnh sửa (/cvs/:id/edit, gồm cả kết quả AI trích xuất)
const cvId = route.params.id ? Number(route.params.id) : null
const isEdit = cvId !== null

const loading = ref(true)
const saving = ref(false)
const loadError = ref('')
const skills = ref([])
const skillSearch = ref('')
const error = ref({ message: '', fields: {} })

// Ảnh hồ sơ CV (tùy chọn)
const imageFile = ref(null)
const imagePreviewUrl = ref('')
const hadExistingImage = ref(false)
const removeExistingImage = ref(false)
const imageInputRef = ref(null)
const imageError = ref('')

function setPreviewUrl(nextUrl) {
  if (imagePreviewUrl.value) {
    URL.revokeObjectURL(imagePreviewUrl.value)
  }
  imagePreviewUrl.value = nextUrl
}

onBeforeUnmount(() => {
  setPreviewUrl('')
})

const form = reactive({
  title: '',
  summary: '',
  skill_ids: [],
  experiences: [],
  educations: [],
})

onMounted(async () => {
  try {
    skills.value = await getSkillsApi()

    if (isEdit) {
      const cv = await getCvApi(cvId)
      form.title = cv.title
      form.summary = cv.summary || ''
      form.skill_ids = cv.skills.map((s) => s.id)
      form.experiences = cv.experiences.map((e) => ({
        company: e.company,
        position: e.position,
        years: e.years === null ? '' : Number(e.years),
        description: e.description || '',
      }))
      form.educations = cv.educations.map((e) => ({
        school: e.school,
        major: e.major,
        degree: e.degree || '',
        start_year: e.start_year ?? '',
        end_year: e.end_year ?? '',
      }))
      if (cv.has_image) {
        hadExistingImage.value = true
        try {
          const blob = await getCvImageBlobApi(cvId)
          setPreviewUrl(URL.createObjectURL(blob))
        } catch {
          // Bỏ qua nếu ảnh không tải được
        }
      }
    }
  } catch (e) {
    loadError.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
})

const filteredSkills = computed(() => {
  const q = skillSearch.value.trim().toLowerCase()
  return q ? skills.value.filter((s) => s.name.toLowerCase().includes(q)) : skills.value
})

function toggleSkill(id) {
  const index = form.skill_ids.indexOf(id)
  if (index === -1) form.skill_ids.push(id)
  else form.skill_ids.splice(index, 1)
}

const itemKeys = new WeakMap()
let nextItemKey = 1
function getItemKey(item) {
  if (!itemKeys.has(item)) {
    itemKeys.set(item, nextItemKey++)
  }
  return itemKeys.get(item)
}

function addExperience() {
  form.experiences.push({ company: '', position: '', years: '', description: '' })
}
function removeExperience(index) {
  form.experiences.splice(index, 1)
}

function addEducation() {
  form.educations.push({ school: '', major: '', degree: '', start_year: '', end_year: '' })
}
function removeEducation(index) {
  form.educations.splice(index, 1)
}

const numOrNull = (v) => (v === '' || v === null || v === undefined ? null : Number(v))
const textOrNull = (v) => (v && String(v).trim() ? String(v).trim() : null)

const err = (key) => error.value.fields[key]

function onImagePicked(event) {
  imageError.value = ''
  const file = event.target.files?.[0]
  if (!file) return

  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
    imageError.value = 'Chỉ hỗ trợ ảnh định dạng JPG, PNG hoặc WebP.'
    if (imageInputRef.value) imageInputRef.value.value = ''
    return
  }
  if (file.size > 2 * 1024 * 1024) {
    imageError.value = 'Kích thước ảnh không được vượt quá 2 MB.'
    if (imageInputRef.value) imageInputRef.value.value = ''
    return
  }

  imageFile.value = file
  removeExistingImage.value = false
  setPreviewUrl(URL.createObjectURL(file))
}

function clearImage() {
  imageFile.value = null
  imageError.value = ''
  if (hadExistingImage.value) {
    removeExistingImage.value = true
  }
  setPreviewUrl('')
  if (imageInputRef.value) imageInputRef.value.value = ''
}

async function submit() {
  saving.value = true
  error.value = { message: '', fields: {} }

  const payload = {
    title: form.title.trim(),
    summary: textOrNull(form.summary),
    skill_ids: form.skill_ids,
    experiences: form.experiences.map((e) => ({
      company: e.company.trim(),
      position: e.position.trim(),
      years: numOrNull(e.years),
      description: textOrNull(e.description),
    })),
    educations: form.educations.map((e) => ({
      school: e.school.trim(),
      major: e.major.trim(),
      degree: textOrNull(e.degree),
      start_year: numOrNull(e.start_year),
      end_year: numOrNull(e.end_year),
    })),
  }

  try {
    let targetId = cvId
    if (isEdit) {
      await updateCvApi(cvId, payload)
    } else {
      const data = await createCvApi(payload)
      targetId = data.cv.id
    }

    if (imageFile.value) {
      const fd = new FormData()
      fd.append('image', imageFile.value)
      await uploadCvImageApi(targetId, fd)
    } else if (isEdit && removeExistingImage.value && hadExistingImage.value) {
      await deleteCvImageApi(targetId)
    }

    router.push({ name: 'cv-detail', params: { id: targetId } })
  } catch (e) {
    error.value = parseApiError(e)
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div style="max-width: 860px; margin: 0 auto;">
    <div style="margin-bottom: 1.25rem;">
      <router-link
        :to="isEdit ? { name: 'cv-detail', params: { id: cvId } } : { name: 'cvs' }"
        style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 600;"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
        {{ isEdit ? 'Quay lại chi tiết CV' : 'Quay lại danh sách CV' }}
      </router-link>
    </div>

    <div style="margin-bottom: 1.5rem;">
      <h1>{{ isEdit ? 'Chỉnh sửa thông tin CV' : 'Tạo hồ sơ CV trực tuyến' }}</h1>
      <p class="muted">Cung cấp đầy đủ kỹ năng và kinh nghiệm để thuật toán AI so khớp việc làm chính xác nhất</p>
    </div>

    <LoadingState v-if="loading" />
    <AlertMessage v-else-if="loadError" :message="loadError" />

    <form v-else @submit.prevent="submit" novalidate>
      <AlertMessage :message="error.message" />

      <!-- Phần 1: Thông tin chung -->
      <div class="card" style="border-radius: 16px; padding: 1.75rem;">
        <h2 style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1.25rem; font-size: 1.2rem;">
          <span style="width: 28px; height: 28px; border-radius: 50%; background: var(--primary-light); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 700;">1</span>
          Thông tin cơ bản
        </h2>

        <!-- Ảnh hồ sơ CV -->
        <div
          style="
            display: flex;
            align-items: center;
            gap: 1.25rem;
            flex-wrap: wrap;
            margin-bottom: 1.25rem;
            padding: 1rem;
            border-radius: 12px;
            border: 1px dashed var(--border-default, var(--border));
            background: var(--bg-elevated, rgba(148, 163, 184, 0.06));
          "
        >
          <div
            style="
              width: 84px;
              height: 84px;
              border-radius: 14px;
              overflow: hidden;
              border: 2px solid var(--border-default, var(--border));
              background: var(--bg-surface, #fff);
              display: flex;
              align-items: center;
              justify-content: center;
              flex-shrink: 0;
            "
          >
            <img
              v-if="imagePreviewUrl"
              :src="imagePreviewUrl"
              alt="Ảnh CV"
              style="width: 100%; height: 100%; object-fit: cover;"
            />
            <svg v-else width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" style="opacity: 0.45;">
              <rect x="3" y="3" width="18" height="18" rx="4"></rect>
              <circle cx="8.5" cy="8.5" r="1.5"></circle>
              <polyline points="21 15 16 10 5 21"></polyline>
            </svg>
          </div>

          <div style="flex: 1; min-width: min(220px, 100%);">
            <div style="font-weight: 600; margin-bottom: 0.25rem;">Ảnh đại diện CV (tùy chọn)</div>
            <p class="muted" style="font-size: 0.85rem; margin: 0 0 0.65rem;">
              Hỗ trợ JPG, PNG, WebP (tối đa 2 MB). Ảnh sẽ hiển thị trên hồ sơ CV và khi nhà tuyển dụng xem đơn của bạn.
            </p>
            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
              <input
                ref="imageInputRef"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                style="display: none;"
                @change="onImagePicked"
              />
              <button class="btn btn-secondary btn-sm" type="button" @click="imageInputRef?.click()">
                {{ imagePreviewUrl ? 'Đổi ảnh khác' : 'Chọn ảnh tải lên' }}
              </button>
              <button
                v-if="imagePreviewUrl"
                class="btn btn-danger btn-sm"
                type="button"
                @click="clearImage"
              >
                Xóa ảnh
              </button>
            </div>
            <div v-if="imageError" class="field-error" style="margin-top: 0.4rem;">{{ imageError }}</div>
          </div>
        </div>

        <div class="form-group">
          <label for="title">Tiêu đề CV <span style="color: var(--danger)">*</span></label>
          <input
            id="title"
            v-model="form.title"
            type="text"
            placeholder="Ví dụ: Kỹ sư phần mềm Fullstack / Chuyên viên Marketing"
            :class="{ invalid: err('title') }"
          />
          <div v-if="err('title')" class="field-error">{{ err('title') }}</div>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label for="summary">Giới thiệu ngắn về bản thân</label>
          <textarea
            id="summary"
            v-model="form.summary"
            placeholder="Tóm tắt mục tiêu nghề nghiệp, thế mạnh nổi bật..."
            style="min-height: 100px;"
            :class="{ invalid: err('summary') }"
          ></textarea>
          <div v-if="err('summary')" class="field-error">{{ err('summary') }}</div>
        </div>
      </div>

      <!-- Phần 2: Kỹ năng -->
      <div class="card" style="border-radius: 16px; padding: 1.75rem;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; gap: 0.5rem;">
          <h2 style="display: flex; align-items: center; gap: 0.5rem; margin: 0; font-size: 1.2rem;">
            <span style="width: 28px; height: 28px; border-radius: 50%; background: var(--primary-light); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 700;">2</span>
            Kỹ năng chuyên môn
          </h2>
          <span class="badge badge-blue">Đã chọn {{ form.skill_ids.length }} kỹ năng</span>
        </div>

        <div class="form-group">
          <input
            v-model="skillSearch"
            type="text"
            placeholder="Tìm kiếm kỹ năng trong danh mục..."
            aria-label="Tìm kỹ năng"
          />
        </div>

        <div class="chips" style="max-height: 220px; overflow-y: auto; padding: 0.25rem; border: 1px dashed var(--border); border-radius: 10px; background: #fafafa;">
          <button
            v-for="skill in filteredSkills"
            :key="skill.id"
            type="button"
            class="chip"
            :class="{ active: form.skill_ids.includes(skill.id) }"
            @click="toggleSkill(skill.id)"
          >
            <span v-if="form.skill_ids.includes(skill.id)">✓ </span>
            {{ skill.name }}
          </button>
        </div>

        <p v-if="filteredSkills.length === 0" class="muted" style="margin-top: 0.5rem;">
          Không tìm thấy kỹ năng nào khớp với từ khóa tìm kiếm.
        </p>
        <div v-if="err('skill_ids') || err('skill_ids.0')" class="field-error" style="margin-top: 0.5rem;">
          {{ err('skill_ids') || err('skill_ids.0') }}
        </div>
      </div>

      <!-- Phần 3: Kinh nghiệm -->
      <div class="card" style="border-radius: 16px; padding: 1.75rem;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 0.5rem;">
          <h2 style="display: flex; align-items: center; gap: 0.5rem; margin: 0; font-size: 1.2rem;">
            <span style="width: 28px; height: 28px; border-radius: 50%; background: var(--primary-light); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 700;">3</span>
            Kinh nghiệm làm việc
          </h2>
          <button type="button" class="btn btn-secondary btn-sm" @click="addExperience">
            + Thêm kinh nghiệm
          </button>
        </div>

        <div v-auto-animate>
          <p v-if="form.experiences.length === 0" key="exp-empty" class="muted" style="margin-bottom: 0;">
            Chưa thêm kinh nghiệm nào. Bấm nút <strong>"+ Thêm kinh nghiệm"</strong> để nhập quá trình công tác.
          </p>

          <div
            v-for="(exp, i) in form.experiences"
            :key="getItemKey(exp)"
            class="repeat-item"
          >
            <div class="repeat-head">
              <span style="color: var(--primary);">#{{ i + 1 }} {{ exp.company ? `- ${exp.company}` : '' }}</span>
              <button type="button" class="btn btn-danger btn-sm" @click="removeExperience(i)">Xóa mục này</button>
            </div>

            <div class="form-row">
              <div class="form-group">
                <label>Công ty / Tổ chức <span style="color: var(--danger)">*</span></label>
                <input v-model="exp.company" type="text" placeholder="Tên công ty" :class="{ invalid: err(`experiences.${i}.company`) }" />
                <div v-if="err(`experiences.${i}.company`)" class="field-error">{{ err(`experiences.${i}.company`) }}</div>
              </div>
              <div class="form-group">
                <label>Vị trí / Chức danh <span style="color: var(--danger)">*</span></label>
                <input v-model="exp.position" type="text" placeholder="Lập trình viên, Quản trị..." :class="{ invalid: err(`experiences.${i}.position`) }" />
                <div v-if="err(`experiences.${i}.position`)" class="field-error">{{ err(`experiences.${i}.position`) }}</div>
              </div>
              <div class="form-group">
                <label>Số năm kinh nghiệm</label>
                <input v-model="exp.years" type="number" min="0" max="60" step="0.5" placeholder="Ví dụ: 2.5" :class="{ invalid: err(`experiences.${i}.years`) }" />
                <div v-if="err(`experiences.${i}.years`)" class="field-error">{{ err(`experiences.${i}.years`) }}</div>
              </div>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
              <label>Mô tả công việc & dự án đã tham gia</label>
              <textarea v-model="exp.description" placeholder="Nhiệm vụ chính, kết quả đạt được..."></textarea>
            </div>
          </div>
        </div>
      </div>

      <!-- Phần 4: Học vấn -->
      <div class="card" style="border-radius: 16px; padding: 1.75rem;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 0.5rem;">
          <h2 style="display: flex; align-items: center; gap: 0.5rem; margin: 0; font-size: 1.2rem;">
            <span style="width: 28px; height: 28px; border-radius: 50%; background: var(--primary-light); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 700;">4</span>
            Trình độ học vấn
          </h2>
          <button type="button" class="btn btn-secondary btn-sm" @click="addEducation">
            + Thêm học vấn
          </button>
        </div>

        <div v-auto-animate>
          <p v-if="form.educations.length === 0" key="edu-empty" class="muted" style="margin-bottom: 0;">
            Chưa thêm học vấn nào. Bấm nút <strong>"+ Thêm học vấn"</strong> để nhập trường học và chuyên ngành.
          </p>

          <div
            v-for="(edu, i) in form.educations"
            :key="getItemKey(edu)"
            class="repeat-item"
          >
          <div class="repeat-head">
            <span style="color: var(--primary);">#{{ i + 1 }} {{ edu.school ? `- ${edu.school}` : '' }}</span>
            <button type="button" class="btn btn-danger btn-sm" @click="removeEducation(i)">Xóa mục này</button>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label>Trường đào tạo <span style="color: var(--danger)">*</span></label>
              <input v-model="edu.school" type="text" placeholder="Đại học / Cao đẳng..." :class="{ invalid: err(`educations.${i}.school`) }" />
              <div v-if="err(`educations.${i}.school`)" class="field-error">{{ err(`educations.${i}.school`) }}</div>
            </div>
            <div class="form-group">
              <label>Chuyên ngành <span style="color: var(--danger)">*</span></label>
              <input v-model="edu.major" type="text" placeholder="Công nghệ thông tin..." :class="{ invalid: err(`educations.${i}.major`) }" />
              <div v-if="err(`educations.${i}.major`)" class="field-error">{{ err(`educations.${i}.major`) }}</div>
            </div>
            <div class="form-group">
              <label>Bằng cấp</label>
              <input v-model="edu.degree" type="text" placeholder="Cử nhân, Kỹ sư, Thạc sĩ..." />
            </div>
          </div>

          <div class="form-row">
            <div class="form-group" style="margin-bottom: 0;">
              <label>Năm bắt đầu</label>
              <input v-model="edu.start_year" type="number" min="1950" max="2100" placeholder="2018" :class="{ invalid: err(`educations.${i}.start_year`) }" />
              <div v-if="err(`educations.${i}.start_year`)" class="field-error">{{ err(`educations.${i}.start_year`) }}</div>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
              <label>Năm kết thúc</label>
              <input v-model="edu.end_year" type="number" min="1950" max="2100" placeholder="2022" :class="{ invalid: err(`educations.${i}.end_year`) }" />
              <div v-if="err(`educations.${i}.end_year`)" class="field-error">{{ err(`educations.${i}.end_year`) }}</div>
            </div>
          </div>
          </div>
        </div>
      </div>

      <!-- Action buttons -->
      <div class="actions" style="margin-top: 1.5rem; justify-content: flex-end;">
        <router-link
          class="btn btn-secondary"
          :to="isEdit ? { name: 'cv-detail', params: { id: cvId } } : { name: 'cvs' }"
        >
          Hủy bỏ
        </router-link>
        <button class="btn" type="submit" :disabled="saving" style="padding: 0.75rem 2rem;">
          <svg v-if="saving" width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
            <circle cx="12" cy="12" r="10" stroke-width="3" stroke-opacity="0.3"></circle>
            <path d="M12 2a10 10 0 0 1 10 10" stroke-width="3"></path>
          </svg>
          <span>{{ saving ? 'Đang lưu CV...' : isEdit ? 'Lưu thay đổi' : 'Hoàn tất & Lưu CV' }}</span>
        </button>
      </div>
    </form>
  </div>
</template>

<style scoped>
@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>
