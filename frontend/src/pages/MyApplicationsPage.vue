<script setup>
import { onMounted, ref } from 'vue'
import { getMyApplicationsApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { formatDate, statusBadgeClass } from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const applications = ref([])
const loading = ref(true)
const errorMessage = ref('')

onMounted(async () => {
  try {
    applications.value = await getMyApplicationsApi()
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div>
    <div style="margin-bottom: 1.5rem;">
      <h1>Việc đã ứng tuyển</h1>
      <p class="muted">Theo dõi trạng thái xử lý các hồ sơ bạn đã nộp cho các vị trí tuyển dụng</p>
    </div>

    <AlertMessage :message="errorMessage" />
    <LoadingState v-if="loading" />

    <div v-else-if="applications.length === 0 && !errorMessage" class="card empty" style="border-radius: 16px;">
      <div style="width: 56px; height: 56px; margin: 0 auto 1rem; border-radius: 50%; background: #eef2ff; color: var(--primary); display: flex; align-items: center; justify-content: center;">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
          <polyline points="14 2 14 8 20 8"></polyline>
          <line x1="16" y1="13" x2="8" y2="13"></line>
          <line x1="16" y1="17" x2="8" y2="17"></line>
        </svg>
      </div>
      <p style="font-weight: 600; margin-bottom: 0.35rem;">Bạn chưa ứng tuyển việc làm nào</p>
      <p class="muted" style="margin-bottom: 1.25rem;">Khám phá các việc làm mới và nộp hồ sơ để tìm kiếm cơ hội phù hợp.</p>
      <router-link class="btn" to="/jobs">Khám phá việc làm ngay →</router-link>
    </div>

    <div v-else v-auto-animate class="grid" style="grid-template-columns: 1fr; gap: 1rem;">
      <div
        v-for="item in applications"
        :key="item.id"
        class="card"
        style="padding: 1.5rem; border-radius: 14px;"
      >
        <div class="list-row">
          <div style="flex: 1; min-width: min(260px, 100%);">
            <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 0.35rem;">
              <h2 class="job-title" style="margin: 0; font-size: 1.25rem;">
                <router-link
                  v-if="item.job.status === 'open'"
                  :to="{ name: 'job-detail', params: { id: item.job.id } }"
                  style="color: #0f172a;"
                >
                  {{ item.job.title }}
                </router-link>
                <span v-else style="color: #64748b;">{{ item.job.title }}</span>
              </h2>
              <span v-if="item.job.status !== 'open'" class="badge" style="font-size: 0.75rem;">
                Tin đã đóng tuyển
              </span>
            </div>

            <div class="job-meta" style="margin-bottom: 0.5rem;">
              <span v-if="item.job.company" style="font-weight: 600; color: var(--primary);">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M3 7v14M21 7v14M6 11h4M6 15h4M14 11h4M14 15h4M9 21v-4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v4M12 3L2 7h20L12 3z"></path></svg>
                {{ item.job.company }}
              </span>
              <span v-if="item.job.location">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                {{ item.job.location }}
              </span>
              <span>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                Nộp ngày {{ formatDate(item.applied_at) }}
              </span>
              <span>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                CV: <strong>{{ item.cv.title }}</strong>
              </span>
            </div>
          </div>

          <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 0.5rem;">
            <span :class="statusBadgeClass(item.status)" style="font-size: 0.85rem; padding: 0.35rem 0.85rem;">
              {{ item.status_label }}
            </span>
            <router-link
              v-if="item.job.status === 'open'"
              :to="{ name: 'job-detail', params: { id: item.job.id } }"
              class="btn btn-secondary btn-sm"
            >
              Xem tin tuyển dụng →
            </router-link>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
