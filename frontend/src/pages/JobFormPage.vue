<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { createJobApi, getMyJobsApi, getSkillsApi, updateJobApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const route = useRoute()
const router = useRouter()

// Cùng một form cho đăng mới (/recruiter/jobs/create) và sửa (/recruiter/jobs/:id/edit)
const jobId = route.params.id ? Number(route.params.id) : null
const isEdit = jobId !== null

const loading = ref(true)
const saving = ref(false)
const loadError = ref('')
const skills = ref([])
const skillSearch = ref('')
const error = ref({ message: '', fields: {} })

const form = reactive({
  title: '',
  description: '',
  location: '',
  salary: '',
  status: 'open',
  openings: 1,
  min_score: 60,
  shortlist_ratio: 3,
  skills: [], // [{ skill_id, importance }]
})

const skillName = computed(() => Object.fromEntries(skills.value.map((s) => [s.id, s.name])))

const filteredSkills = computed(() => {
  const q = skillSearch.value.trim().toLowerCase()
  return q ? skills.value.filter((s) => s.name.toLowerCase().includes(q)) : skills.value
})

// Lỗi của mảng kỹ năng có thể nằm ở khóa "skills" hoặc "skills.0.skill_id"...
const skillsError = computed(() => {
  const entry = Object.entries(error.value.fields).find(([key]) => key === 'skills' || key.startsWith('skills.'))
  return entry ? entry[1] : ''
})

const err = (key) => error.value.fields[key]

onMounted(async () => {
  try {
    skills.value = await getSkillsApi()

    if (isEdit) {
      // Lấy từ danh sách tin của công ty mình: tin của công ty khác sẽ không có trong đó.
      const mine = await getMyJobsApi()
      const job = mine.find((item) => item.id === jobId)

      if (!job) {
        loadError.value = 'Không tìm thấy tin tuyển dụng hoặc bạn không có quyền sửa tin này.'
      } else {
        form.title = job.title
        form.description = job.description
        form.location = job.location || ''
        form.salary = job.salary || ''
        form.status = job.status
        form.openings = Number(job.openings ?? 1)
        form.min_score = Number(job.min_score ?? 60)
        form.shortlist_ratio = Number(job.shortlist_ratio ?? 3)
        form.skills = job.skills.map((s) => ({
          skill_id: s.id,
          importance: Number(s.pivot?.importance ?? 2),
          required: Boolean(s.pivot?.required),
        }))
      }
    }
  } catch (e) {
    loadError.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
})

function isSelected(id) {
  return form.skills.some((item) => item.skill_id === id)
}

function toggleSkill(id) {
  const index = form.skills.findIndex((item) => item.skill_id === id)
  if (index === -1) form.skills.push({ skill_id: id, importance: 2 })
  else form.skills.splice(index, 1)
}

function removeSkill(index) {
  form.skills.splice(index, 1)
}

async function submit() {
  saving.value = true
  error.value = { message: '', fields: {} }

  const textOrNull = (v) => (v && v.trim() ? v.trim() : null)

  const payload = {
    title: form.title.trim(),
    description: form.description.trim(),
    location: textOrNull(form.location),
    salary: textOrNull(form.salary),
    status: form.status,
    openings: Number(form.openings),
    min_score: Number(form.min_score),
    shortlist_ratio: Number(form.shortlist_ratio),
    skills: form.skills.map((item) => ({
      skill_id: item.skill_id,
      importance: item.importance,
      required: item.required,
    })),
  }

  try {
    if (isEdit) await updateJobApi(jobId, payload)
    else await createJobApi(payload)

    router.push({ name: 'recruiter-jobs', query: { saved: isEdit ? 'updated' : 'created' } })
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
        :to="{ name: 'recruiter-jobs' }"
        style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 600;"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
        Quay lại danh sách tin tuyển dụng
      </router-link>
    </div>

    <div style="margin-bottom: 1.5rem;">
      <h1>{{ isEdit ? 'Chỉnh sửa tin tuyển dụng' : 'Đăng tin tuyển dụng mới' }}</h1>
      <p class="muted">Nhập đầy đủ thông tin vị trí và các yêu cầu kỹ năng cần thiết</p>
    </div>

    <LoadingState v-if="loading" />
    <AlertMessage v-else-if="loadError" :message="loadError" />

    <form v-else @submit.prevent="submit" novalidate>
      <AlertMessage :message="error.message" />

      <!-- Phần 1: Thông tin cơ bản -->
      <div class="card" style="border-radius: 16px; padding: 1.75rem;">
        <h2 style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1.25rem; font-size: 1.2rem;">
          <span style="width: 28px; height: 28px; border-radius: 50%; background: var(--primary-light); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 700;">1</span>
          Thông tin vị trí tuyển dụng
        </h2>

        <div class="form-group">
          <label for="title">Tiêu đề vị trí <span style="color: var(--danger)">*</span></label>
          <input
            id="title"
            v-model="form.title"
            type="text"
            placeholder="Ví dụ: Lập trình viên Backend NodeJS / Frontend React"
            :class="{ invalid: err('title') }"
          />
          <div v-if="err('title')" class="field-error">{{ err('title') }}</div>
        </div>

        <div class="form-group">
          <label for="description">Mô tả công việc & Yêu cầu chi tiết <span style="color: var(--danger)">*</span></label>
          <textarea
            id="description"
            v-model="form.description"
            style="min-height: 180px;"
            placeholder="Mô tả trách nhiệm công việc, quyền lợi ứng viên..."
            :class="{ invalid: err('description') }"
          ></textarea>
          <div v-if="err('description')" class="field-error">{{ err('description') }}</div>
        </div>

        <div class="form-row">
          <div class="form-group" style="margin-bottom: 0;">
            <label for="location">Địa điểm làm việc</label>
            <input
              id="location"
              v-model="form.location"
              type="text"
              placeholder="Ví dụ: Cầu Giấy, Hà Nội hoặc Remote"
              :class="{ invalid: err('location') }"
            />
            <div v-if="err('location')" class="field-error">{{ err('location') }}</div>
          </div>

          <div class="form-row" style="margin-top: 1.25rem;">
            <div class="form-group" style="margin-bottom: 0;">
              <label for="openings">Số lượng cần tuyển</label>
              <input id="openings" v-model.number="form.openings" type="number" min="1" max="1000" :class="{ invalid: err('openings') }" />
              <div v-if="err('openings')" class="field-error">{{ err('openings') }}</div>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
              <label for="min-score">Điểm tối thiểu (0 - 100)</label>
              <input id="min-score" v-model.number="form.min_score" type="number" min="0" max="100" step="1" :class="{ invalid: err('min_score') }" />
              <div v-if="err('min_score')" class="field-error">{{ err('min_score') }}</div>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
              <label for="shortlist-ratio">Ứng viên đề cử / vị trí</label>
              <input id="shortlist-ratio" v-model.number="form.shortlist_ratio" type="number" min="1" max="10" :class="{ invalid: err('shortlist_ratio') }" />
              <div v-if="err('shortlist_ratio')" class="field-error">{{ err('shortlist_ratio') }}</div>
            </div>
          </div>
          <p class="hint" style="margin-top: 0.75rem;">Số đề cử mục tiêu = số lượng tuyển × hệ số đề cử; hòa điểm ở vị trí cuối được giữ cùng hạng.</p>
          <div class="form-group" style="margin-bottom: 0;">
            <label for="salary">Mức lương</label>
            <input
              id="salary"
              v-model="form.salary"
              type="text"
              placeholder="Ví dụ: 15 - 25 triệu hoặc Thỏa thuận"
              :class="{ invalid: err('salary') }"
            />
            <div v-if="err('salary')" class="field-error">{{ err('salary') }}</div>
          </div>
          <div class="form-group" style="margin-bottom: 0;">
            <label for="status">Trạng thái tin</label>
            <select id="status" v-model="form.status">
              <option value="open">Đang mở tuyển dụng</option>
              <option value="closed">Đã đóng tuyển</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Phần 2: Kỹ năng yêu cầu -->
      <div class="card" style="border-radius: 16px; padding: 1.75rem;">
        <h2 style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1.25rem; font-size: 1.2rem;">
          <span style="width: 28px; height: 28px; border-radius: 50%; background: var(--primary-light); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 700;">2</span>
          Kỹ năng yêu cầu và Mức độ quan trọng
        </h2>

        <div class="form-group">
          <input
            v-model="skillSearch"
            type="text"
            placeholder="Tìm kiếm kỹ năng trong danh mục..."
            aria-label="Tìm kỹ năng"
          />
        </div>

        <div class="chips" style="max-height: 200px; overflow-y: auto; padding: 0.5rem; border: 1px dashed var(--border); border-radius: 10px; background: #fafafa;">
          <button
            v-for="skill in filteredSkills"
            :key="skill.id"
            type="button"
            class="chip"
            :class="{ active: isSelected(skill.id) }"
            @click="toggleSkill(skill.id)"
          >
            <span v-if="isSelected(skill.id)">✓ </span>
            {{ skill.name }}
          </button>
        </div>

        <p v-if="filteredSkills.length === 0" class="muted" style="margin-top: 0.5rem;">
          Không tìm thấy kỹ năng phù hợp.
        </p>
        <div v-if="skillsError" class="field-error" style="margin-top: 0.5rem;">
          {{ skillsError }}
        </div>

        <div style="margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px solid var(--border);">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
            <h3 style="font-size: 1.05rem; font-weight: 700; color: #0f172a; margin: 0;">
              Kỹ năng đã chọn ({{ form.skills.length }})
            </h3>
            <span class="hint">Cần ít nhất một kỹ năng để đăng tin</span>
          </div>

          <div v-auto-animate>
            <p v-if="form.skills.length === 0" key="skills-empty" class="muted">
              Chưa chọn kỹ năng nào. Vui lòng bấm vào các kỹ năng ở danh mục trên.
            </p>

            <div
              v-for="(item, i) in form.skills"
              :key="item.skill_id"
              class="repeat-item"
              style="background: #ffffff; border-radius: 10px; margin-bottom: 0.75rem; padding: 0.85rem 1rem;"
            >
              <div style="display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
                <strong style="font-size: 0.95rem; color: #0f172a;">
                  {{ skillName[item.skill_id] }}
                </strong>

                <div style="display: flex; align-items: center; gap: 0.75rem;">
                  <label :for="`importance-${item.skill_id}`" class="muted" style="margin: 0; font-size: 0.85rem;">
                    Mức độ:
                  </label>
                  <select
                    :id="`importance-${item.skill_id}`"
                    v-model.number="item.importance"
                    style="width: 130px; padding: 0.35rem 0.6rem; font-size: 0.85rem;"
                  >
                    <option :value="1">Thấp</option>
                    <option :value="2">Trung bình</option>
                    <option :value="3">Cao</option>
                  </select>

                  <label :for="`required-${item.skill_id}`" class="muted" style="display: flex; align-items: center; gap: 0.35rem; margin: 0; font-size: 0.85rem;">
                    <input :id="`required-${item.skill_id}`" v-model="item.required" type="checkbox" style="width: auto;" />
                    Bắt buộc
                  </label>

                  <button
                    type="button"
                    class="btn btn-danger btn-sm"
                    style="padding: 0.3rem 0.65rem;"
                    @click="removeSkill(i)"
                    title="Bỏ kỹ năng này"
                  >
                    Bỏ
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Action buttons -->
      <div class="actions" style="margin-top: 1.5rem; justify-content: flex-end;">
        <router-link class="btn btn-secondary" :to="{ name: 'recruiter-jobs' }">
          Hủy bỏ
        </router-link>
        <button class="btn" type="submit" :disabled="saving" style="padding: 0.75rem 2rem;">
          <svg v-if="saving" width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
            <circle cx="12" cy="12" r="10" stroke-width="3" stroke-opacity="0.3"></circle>
            <path d="M12 2a10 10 0 0 1 10 10" stroke-width="3"></path>
          </svg>
          <span>{{ saving ? 'Đang lưu tin...' : isEdit ? 'Lưu thay đổi tin' : 'Đăng tin tuyển dụng' }}</span>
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
