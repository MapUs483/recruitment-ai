<script setup>
import { onMounted, ref } from 'vue'
import {
  getCandidateRecommendationsApi,
  getCvsApi,
  runCandidateAiMatchingApi,
} from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { formatDate } from '../utils/display'
import AiMatchSummary from '../components/AiMatchSummary.vue'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const loading = ref(true)
const loadingRecs = ref(false)
const cvs = ref([])
const selectedCvId = ref('')
const recommendations = ref([])
const notice = ref('')
const errorMessage = ref('')

// Lưu kết quả AI theo từng job_id để ứng viên có thể bấm phân tích sâu từng tin.
const aiResults = ref({})
const aiErrors = ref({})
const aiLoadingId = ref(null)

async function loadRecommendations(cvId) {
  loadingRecs.value = true
  errorMessage.value = ''
  notice.value = ''
  aiResults.value = {}
  aiErrors.value = {}
  try {
    const data = await getCandidateRecommendationsApi(cvId ? { cv_id: cvId, limit: 15 } : { limit: 15 })
    recommendations.value = data.recommendations || []
    notice.value = data.notice || ''
    if (data.cv?.id) {
      selectedCvId.value = data.cv.id
    }
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loadingRecs.value = false
  }
}

onMounted(async () => {
  try {
    const list = await getCvsApi()
    cvs.value = list
    if (list.length) {
      selectedCvId.value = list[0].id
      await loadRecommendations(list[0].id)
    } else {
      notice.value = 'Bạn chưa có CV nào. Hãy tạo CV hoặc tải file CV lên để nhận gợi ý việc làm phù hợp.'
    }
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
})

async function analyzeWithAi(jobId) {
  if (!selectedCvId.value) return
  aiLoadingId.value = jobId
  aiErrors.value = { ...aiErrors.value, [jobId]: '' }
  try {
    const data = await runCandidateAiMatchingApi({
      job_id: jobId,
      cv_id: selectedCvId.value,
    })
    aiResults.value = { ...aiResults.value, [jobId]: data }
  } catch (e) {
    aiErrors.value = { ...aiErrors.value, [jobId]: parseApiError(e).message }
  } finally {
    aiLoadingId.value = null
  }
}
</script>

<template>
  <div style="max-width: 960px; margin: 0 auto;">
    <div style="margin-bottom: 1.75rem;">
      <h1 style="margin-bottom: 0.4rem;">Gợi ý việc làm phù hợp</h1>
      <p class="muted" style="margin: 0;">
        Hệ thống đối chiếu kỹ năng trong CV của bạn với các tin tuyển dụng đang mở để gợi ý vị trí phù hợp nhất, kèm phân tích chi tiết bằng AI.
      </p>
    </div>

    <AlertMessage :message="errorMessage" />
    <LoadingState v-if="loading" text="Đang tải danh sách CV và gợi ý việc làm..." />

    <template v-else>
      <!-- Thanh chọn CV -->
      <div
        v-if="cvs.length"
        class="card"
        style="
          border-radius: 16px;
          padding: 1.25rem 1.5rem;
          margin-bottom: 1.5rem;
          display: flex;
          align-items: flex-end;
          justify-content: space-between;
          gap: 1rem;
          flex-wrap: wrap;
        "
      >
        <div class="form-group" style="margin: 0; flex: 1; min-width: min(240px, 100%);">
          <label for="rec-cv">Chọn CV để hệ thống gợi ý việc làm</label>
          <select
            id="rec-cv"
            v-model.number="selectedCvId"
            :disabled="loadingRecs"
            @change="loadRecommendations(selectedCvId)"
          >
            <option v-for="cv in cvs" :key="cv.id" :value="cv.id">
              {{ cv.title }}{{ cv.is_uploaded ? ' (CV tải lên)' : ' (CV trực tuyến)' }}
            </option>
          </select>
        </div>

        <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
          <button
            class="btn btn-secondary btn-sm"
            type="button"
            :disabled="loadingRecs"
            @click="loadRecommendations(selectedCvId)"
          >
            {{ loadingRecs ? 'Đang lọc...' : 'Làm mới gợi ý' }}
          </button>
          <router-link :to="{ name: 'cv-detail', params: { id: selectedCvId } }" class="btn btn-secondary btn-sm">
            Xem CV này
          </router-link>
        </div>
      </div>

      <!-- Chưa có CV -->
      <div v-if="cvs.length === 0" class="card" style="border-radius: 18px; padding: 2rem; text-align: center;">
        <p style="font-weight: 600; margin-bottom: 0.4rem;">Bạn chưa có CV nào trong hệ thống.</p>
        <p class="muted" style="margin-bottom: 1.25rem;">Hãy tạo CV trực tuyến hoặc tải lên file PDF/DOCX để hệ thống gợi ý việc làm phù hợp.</p>
        <div class="actions" style="justify-content: center;">
          <router-link class="btn" to="/cvs/create">Tạo CV trực tuyến</router-link>
          <router-link class="btn btn-secondary" to="/cvs/upload">Tải file CV</router-link>
        </div>
      </div>

      <LoadingState v-else-if="loadingRecs" text="Đang tìm các việc làm phù hợp với CV của bạn..." />

      <template v-else>
        <AlertMessage v-if="notice" type="info" :message="notice" />

        <div v-if="recommendations.length" v-auto-animate style="display: flex; flex-direction: column; gap: 1.25rem;">
          <div
            v-for="item in recommendations"
            :key="item.job.id"
            class="card"
            style="border-radius: 18px; padding: 1.6rem;"
          >
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap;">
              <div>
                <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap; margin-bottom: 0.35rem;">
                  <router-link
                    :to="{ name: 'job-detail', params: { id: item.job.id } }"
                    style="font-size: 1.2rem; font-weight: 700; color: var(--text-primary); text-decoration: none;"
                  >
                    {{ item.job.title }}
                  </router-link>
                  <span class="badge badge-green" style="font-weight: 700;">
                    Khớp {{ item.score }}% kỹ năng ({{ item.matched_count }}/{{ item.total_required }})
                  </span>
                  <span v-if="item.applied" class="badge badge-blue">Đã ứng tuyển</span>
                </div>

                <div class="job-meta" style="margin-bottom: 0.85rem;">
                  <span v-if="item.job.company" style="font-weight: 600;">{{ item.job.company.name }}</span>
                  <span v-if="item.job.location">{{ item.job.location }}</span>
                  <span v-if="item.job.salary" class="badge badge-green">{{ item.job.salary }}</span>
                  <span>Đăng {{ formatDate(item.job.created_at) }}</span>
                </div>
              </div>

              <div style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
                <button
                  type="button"
                  class="btn btn-secondary btn-sm"
                  :disabled="aiLoadingId === item.job.id"
                  @click="analyzeWithAi(item.job.id)"
                >
                  {{ aiLoadingId === item.job.id ? 'AI đang phân tích...' : 'AI đánh giá chi tiết' }}
                </button>
                <router-link :to="{ name: 'job-detail', params: { id: item.job.id } }" class="btn btn-sm">
                  Xem &amp; Ứng tuyển
                </router-link>
              </div>
            </div>

            <!-- Kỹ năng khớp / chưa có -->
            <div style="display: flex; flex-direction: column; gap: 0.45rem;">
              <div v-if="item.matched_skills.length" class="chips" style="align-items: center;">
                <span class="muted" style="font-size: 0.85rem; margin-right: 0.25rem;">Kỹ năng khớp:</span>
                <span v-for="s in item.matched_skills" :key="`rm-${item.job.id}-${s}`" class="badge badge-green">{{ s }}</span>
              </div>
              <div v-if="item.missing_skills.length" class="chips" style="align-items: center;">
                <span class="muted" style="font-size: 0.85rem; margin-right: 0.25rem;">Chưa có trong CV:</span>
                <span v-for="s in item.missing_skills" :key="`rx-${item.job.id}-${s}`" class="badge badge-yellow">{{ s }}</span>
              </div>
            </div>

            <Transition name="panel-reveal">
              <AlertMessage v-if="aiErrors[item.job.id]" :message="aiErrors[item.job.id]" style="margin-top: 0.85rem;" />
            </Transition>
            <Transition name="panel-reveal">
              <AiMatchSummary v-if="aiResults[item.job.id]" :result="aiResults[item.job.id]" />
            </Transition>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>
