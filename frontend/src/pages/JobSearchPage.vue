<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { getJobsApi, getSkillsApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'

const route = useRoute()
const router = useRouter()

const skills = ref([])
const jobs = ref([])
const meta = reactive({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(true)
const errorMessage = ref('')
const form = reactive({ keyword: '', location: '', skill: '' })

// Danh sách gợi ý từ khóa tìm kiếm nhanh
const popularKeywords = ['React', 'Python', 'Golang', 'Node.js', 'DevOps', 'Product Manager', 'Remote', 'Hà Nội', 'TP.HCM']

// Danh sách đầy đủ 63 tỉnh thành Việt Nam + Remote
const allLocations = [
  'Hà Nội',
  'Hồ Chí Minh',
  'Đà Nẵng',
  'Hải Phòng',
  'Cần Thơ',
  'Remote (Từ xa)',
  'An Giang',
  'Bà Rịa - Vũng Tàu',
  'Bắc Giang',
  'Bắc Kạn',
  'Bạc Liêu',
  'Bắc Ninh',
  'Bến Tre',
  'Bình Định',
  'Bình Dương',
  'Bình Phước',
  'Bình Thuận',
  'Cà Mau',
  'Cao Bằng',
  'Đắk Lắk',
  'Đắk Nông',
  'Điện Biên',
  'Đồng Nai',
  'Đồng Tháp',
  'Gia Lai',
  'Hà Giang',
  'Hà Nam',
  'Hà Tĩnh',
  'Hải Dương',
  'Hậu Giang',
  'Hòa Bình',
  'Hưng Yên',
  'Khánh Hòa',
  'Kiên Giang',
  'Kon Tum',
  'Lai Châu',
  'Lâm Đồng',
  'Lạng Sơn',
  'Lào Cai',
  'Long An',
  'Nam Định',
  'Nghệ An',
  'Ninh Bình',
  'Ninh Thuận',
  'Phú Thọ',
  'Phú Yên',
  'Quảng Bình',
  'Quảng Nam',
  'Quảng Ngãi',
  'Quảng Ninh',
  'Quảng Trị',
  'Sóc Trăng',
  'Sơn La',
  'Tây Ninh',
  'Thái Bình',
  'Thái Nguyên',
  'Thanh Hóa',
  'Thừa Thiên Huế',
  'Tiền Giang',
  'Trà Vinh',
  'Tuyên Quang',
  'Vĩnh Long',
  'Vĩnh Phúc',
  'Yên Bái'
]

const selectedLocations = ref([])
const showLocationDropdown = ref(false)
const locationSearchQuery = ref('')

const filteredLocations = computed(() => {
  if (!locationSearchQuery.value.trim()) return allLocations
  const q = locationSearchQuery.value.toLowerCase().trim()
  return allLocations.filter(loc => loc.toLowerCase().includes(q))
})

function toggleLocation(loc) {
  const index = selectedLocations.value.indexOf(loc)
  if (index > -1) {
    selectedLocations.value.splice(index, 1)
  } else {
    selectedLocations.value.push(loc)
  }
  form.location = selectedLocations.value.join(', ')
  search()
}

function clearLocations() {
  selectedLocations.value = []
  form.location = ''
  search()
}

function removeLocation(loc, e) {
  e.stopPropagation()
  toggleLocation(loc)
}

function onWindowClick(e) {
  const target = e.target
  if (!target.closest('.location-selector-box')) {
    showLocationDropdown.value = false
  }
}

function formatDate(value) {
  if (!value) return ''
  const date = new Date(value)
  const now = new Date()
  const diffDays = Math.floor((now - date) / (1000 * 60 * 60 * 24))
  if (diffDays === 0) return 'Hôm nay'
  if (diffDays === 1) return 'Hôm qua'
  if (diffDays < 7) return `${diffDays} ngày trước`
  return date.toLocaleDateString('vi-VN')
}

// Bộ lọc nằm trên URL (?keyword=...&page=2)
function syncFormFromQuery() {
  form.keyword = typeof route.query.keyword === 'string' ? route.query.keyword : ''
  form.location = typeof route.query.location === 'string' ? route.query.location : ''
  form.skill = route.query.skill ? Number(route.query.skill) : ''
  selectedLocations.value = form.location ? form.location.split(',').map((s) => s.trim()).filter(Boolean) : []
}

async function load() {
  loading.value = true
  errorMessage.value = ''

  const params = { page: Number(route.query.page) || 1 }
  if (form.keyword) params.keyword = form.keyword
  if (form.location) params.location = form.location
  if (form.skill) params.skill = form.skill

  try {
    const data = await getJobsApi(params)
    jobs.value = data.data
    meta.current_page = data.current_page
    meta.last_page = data.last_page
    meta.total = data.total
  } catch (e) {
    jobs.value = []
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

async function search() {
  const query = {}
  if (form.keyword.trim()) query.keyword = form.keyword.trim()
  if (form.location.trim()) query.location = form.location.trim()
  if (form.skill) query.skill = String(form.skill)

  const failure = await router.push({ name: 'jobs', query })
  if (failure) load()
}

function applyQuickKeyword(kw) {
  form.keyword = kw
  search()
}

function reset() {
  form.keyword = ''
  form.location = ''
  form.skill = ''
  selectedLocations.value = []
  router.push({ name: 'jobs' })
}

function goPage(page) {
  router.push({ name: 'jobs', query: { ...route.query, page: String(page) } })
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

watch(
  () => route.query,
  () => {
    if (route.name !== 'jobs') return
    syncFormFromQuery()
    load()
  },
  { immediate: true },
)

onMounted(async () => {
  window.addEventListener('click', onWindowClick)
  try {
    skills.value = await getSkillsApi()
  } catch {
    // Không tải được danh mục kỹ năng, tiếp tục với các bộ lọc khác
  }
})

onUnmounted(() => {
  window.removeEventListener('click', onWindowClick)
})
</script>

<template>
  <div>
    <!-- Hero Header Section -->
    <section class="hero-section">
      <div class="hero-eyebrow">
        <span>Tuyển dụng &amp; Đối chiếu hồ sơ</span>
      </div>

      <h1 class="hero-title">
        Tìm việc làm phù hợp với kỹ năng trên CV của bạn
      </h1>

      <p class="hero-desc">
        Tìm kiếm vị trí đang mở tuyển theo từ khóa, địa điểm và kỹ năng chuyên môn để đối chiếu trực tiếp với hồ sơ ứng tuyển.
      </p>

      <!-- Search Console -->
      <form class="search-console" @submit.prevent="search">
        <div class="search-console-grid">
          <!-- Keyword input -->
          <div class="console-field">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="11" cy="11" r="8" />
              <line x1="21" y1="21" x2="16.65" y2="16.65" />
            </svg>
            <input
              id="keyword"
              v-model="form.keyword"
              type="text"
              placeholder="Chức danh hoặc kỹ năng"
            />
          </div>

          <!-- Location Multi-Select -->
          <div class="console-field location-selector-box" style="position: relative; cursor: pointer;" @click="showLocationDropdown = !showLocationDropdown">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" />
              <circle cx="12" cy="10" r="3" />
            </svg>

            <div style="flex: 1; display: flex; align-items: center; gap: 4px; overflow: hidden; white-space: nowrap;">
              <template v-if="selectedLocations.length === 0">
                <span style="color: var(--text-tertiary); font-size: 14px;">Khu vực</span>
              </template>
              <template v-else-if="selectedLocations.length <= 2">
                <span
                  v-for="loc in selectedLocations"
                  :key="loc"
                  class="badge badge-blue"
                  style="padding: 2px 6px; font-size: 12px;"
                >
                  {{ loc }}
                  <span style="cursor: pointer; font-weight: 500;" @click="removeLocation(loc, $event)">×</span>
                </span>
              </template>
              <template v-else>
                <span class="badge badge-blue" style="padding: 2px 8px; font-size: 12px;">
                  {{ selectedLocations.length }} khu vực
                </span>
              </template>
            </div>

            <svg
              width="16"
              height="16"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.5"
              stroke-linecap="round"
              stroke-linejoin="round"
              :style="{ transform: showLocationDropdown ? 'rotate(180deg)' : 'rotate(0deg)', transition: 'transform 150ms cubic-bezier(0.22, 1, 0.36, 1)' }"
            >
              <polyline points="6 9 12 15 18 9" />
            </svg>

            <Transition name="panel-reveal">
              <div
                v-if="showLocationDropdown"
                class="location-dropdown-panel"
                style="position: absolute; top: calc(100% + 8px); left: 0; width: 320px; max-width: 90vw; background: var(--bg-surface); border: 1px solid var(--border-default); border-radius: 12px; box-shadow: var(--shadow-lg); z-index: 1000; padding: 12px; display: flex; flex-direction: column; gap: 8px;"
                @click.stop
              >
                <div>
                  <input
                    v-model="locationSearchQuery"
                    type="text"
                    placeholder="Tìm tỉnh thành"
                    style="width: 100%; min-height: 36px; padding: 6px 12px; border-radius: 8px; font-size: 13px; background: var(--bg-subtle); border: 1px solid var(--border-default); color: var(--text-primary);"
                    @click.stop
                  />
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; padding: 0 4px;">
                  <span class="muted mono">{{ selectedLocations.length }} đã chọn</span>
                  <button
                    v-if="selectedLocations.length"
                    type="button"
                    style="background: none; border: none; color: var(--danger); font-size: 12px; font-weight: 500; cursor: pointer; padding: 0;"
                    @click="clearLocations"
                  >
                    Xóa chọn
                  </button>
                </div>

                <div style="max-height: 240px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px; padding-right: 4px;">
                  <label
                    v-for="loc in filteredLocations"
                    :key="loc"
                    style="display: flex; align-items: center; gap: 8px; min-height: 36px; padding: 4px 8px; border-radius: 8px; cursor: pointer; user-select: none; transition: background-color 150ms cubic-bezier(0.22, 1, 0.36, 1);"
                    :style="{ background: selectedLocations.includes(loc) ? 'var(--bg-subtle)' : 'transparent' }"
                  >
                    <input
                      type="checkbox"
                      :checked="selectedLocations.includes(loc)"
                      style="width: 16px; height: 16px; accent-color: var(--accent); cursor: pointer;"
                      @change="toggleLocation(loc)"
                    />
                    <span style="font-size: 14px; font-weight: 400; color: var(--text-primary);">
                      {{ loc }}
                    </span>
                  </label>
                  <div v-if="filteredLocations.length === 0" style="padding: 16px; text-align: center; font-size: 13px;" class="muted">
                    Không tìm thấy tỉnh thành phù hợp
                  </div>
                </div>
              </div>
            </Transition>
          </div>

          <!-- Skill select -->
          <div class="console-field">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="16 18 22 12 16 6" />
              <polyline points="8 6 2 12 8 18" />
            </svg>
            <select id="skill" v-model="form.skill">
              <option value="">Tất cả kỹ năng</option>
              <option v-for="s in skills" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
          </div>

          <!-- Action Buttons -->
          <div class="console-actions">
            <button class="btn" type="submit">
              <span>Tìm kiếm</span>
            </button>
            <button
              v-if="form.keyword || form.location || form.skill"
              class="btn btn-secondary btn-sm"
              type="button"
              @click="reset"
              title="Đặt lại bộ lọc"
            >
              Đặt lại
            </button>
          </div>
        </div>
      </form>

      <!-- Quick suggestions -->
      <div class="quick-tags">
        <span class="quick-tag-label">Từ khóa phổ biến</span>
        <button
          v-for="kw in popularKeywords"
          :key="kw"
          type="button"
          class="quick-tag-pill"
          @click="applyQuickKeyword(kw)"
        >
          {{ kw }}
        </button>
      </div>
    </section>

    <!-- Error Message -->
    <AlertMessage :message="errorMessage" />

    <!-- Static Skeleton Loading State -->
    <div v-if="loading" class="grid" style="grid-template-columns: 1fr; gap: 16px;">
      <div v-for="i in 3" :key="i" class="card" style="padding: 20px 24px; margin-bottom: 0;">
        <div style="display: flex; gap: 16px; align-items: flex-start;">
          <div class="skeleton" style="width: 44px; height: 44px; border-radius: 8px; flex-shrink: 0;"></div>
          <div style="flex: 1;">
            <div class="skeleton" style="width: 55%; height: 20px; margin-bottom: 12px;"></div>
            <div class="skeleton" style="width: 35%; height: 16px; margin-bottom: 16px;"></div>
            <div class="skeleton" style="width: 85%; height: 16px; margin-bottom: 8px;"></div>
            <div class="skeleton" style="width: 70%; height: 16px;"></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <template v-else>
      <div v-if="!errorMessage" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
        <span class="muted">
          <span class="mono" style="color: var(--text-primary); font-weight: 500;">{{ meta.total }}</span> vị trí đang tuyển dụng
        </span>
      </div>

      <!-- Empty State -->
      <div v-if="jobs.length === 0 && !errorMessage" class="card empty" style="padding: 48px 24px;">
        <h3 style="margin-bottom: 8px;">Không tìm thấy công việc phù hợp</h3>
        <p class="muted" style="max-width: 420px; margin: 0 auto 20px;">
          Thử từ khóa khác hoặc đặt lại bộ lọc để xem toàn bộ tin đang mở tuyển
        </p>
        <button class="btn btn-secondary btn-sm" type="button" @click="reset">
          Đặt lại bộ lọc
        </button>
      </div>

      <!-- Job Cards List -->
      <div v-else v-auto-animate class="grid" style="grid-template-columns: 1fr; gap: 16px;">
        <article
          v-for="job in jobs"
          :key="job.id"
          class="job-card-modern"
        >
          <div class="list-row" style="margin-bottom: 12px;">
            <div style="display: flex; gap: 16px; align-items: flex-start; flex: 1;">
              <div class="company-monogram">
                {{ job.company?.name ? job.company.name.charAt(0).toUpperCase() : 'VN' }}
              </div>

              <div style="flex: 1;">
                <h2 class="job-title">
                  <router-link :to="{ name: 'job-detail', params: { id: job.id } }" class="job-link">
                    {{ job.title }}
                  </router-link>
                </h2>

                <div class="job-meta">
                  <span v-if="job.company" class="job-company" style="color: var(--text-secondary); font-weight: 500;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2" /><line x1="9" y1="22" x2="9" y2="22.01" /><line x1="15" y1="22" x2="15" y2="22.01" /><line x1="9" y1="18" x2="9" y2="18.01" /><line x1="15" y1="18" x2="15" y2="18.01" /><line x1="9" y1="14" x2="9" y2="14.01" /><line x1="15" y1="14" x2="15" y2="14.01" /><line x1="9" y1="10" x2="9" y2="10.01" /><line x1="15" y1="10" x2="15" y2="10.01" /></svg>
                    {{ job.company.name }}
                  </span>

                  <span v-if="job.location" class="job-location">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></svg>
                    {{ job.location }}
                  </span>

                  <span v-if="job.salary" class="badge badge-green mono">
                    {{ job.salary }}
                  </span>

                  <span class="job-time mono" style="font-size: 12px;">
                    {{ formatDate(job.created_at) }}
                  </span>
                </div>
              </div>
            </div>

            <router-link
              :to="{ name: 'job-detail', params: { id: job.id } }"
              class="btn btn-secondary btn-sm"
              style="white-space: nowrap;"
            >
              Xem chi tiết
            </router-link>
          </div>

          <p class="clamp-2 job-desc" style="margin: 4px 0 16px; font-size: 14px;">
            {{ job.description }}
          </p>

          <!-- Skills tags -->
          <div v-if="job.skills && job.skills.length" class="chips" style="padding-top: 12px; border-top: 1px solid var(--border-subtle); margin-top: auto;">
            <span v-for="skill in job.skills" :key="skill.id" class="badge">
              {{ skill.name }}
            </span>
          </div>
        </article>
      </div>

      <!-- Pagination -->
      <div v-if="meta.last_page > 1" class="pagination">
        <button
          class="btn btn-secondary btn-sm"
          type="button"
          :disabled="meta.current_page <= 1"
          @click="goPage(meta.current_page - 1)"
        >
          Trang trước
        </button>
        <span class="pagination-text">Trang {{ meta.current_page }} / {{ meta.last_page }}</span>
        <button
          class="btn btn-secondary btn-sm"
          type="button"
          :disabled="meta.current_page >= meta.last_page"
          @click="goPage(meta.current_page + 1)"
        >
          Trang sau
        </button>
      </div>
    </template>
  </div>
</template>
