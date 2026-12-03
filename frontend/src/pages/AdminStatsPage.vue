<script setup>
import { onMounted, ref } from 'vue'
import { getAdminStatsApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { APPLICATION_STATUS_LABELS } from '../utils/display'
import { useAnimatedNumber } from '../composables/useAnimatedNumber'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'
import BarChart from '../components/BarChart.vue'

const stats = ref(null)
const animatedUsersTotal = useAnimatedNumber(() => stats.value?.users?.total, { duration: 560 })
const animatedJobsTotal = useAnimatedNumber(() => stats.value?.jobs?.total, { duration: 560 })
const animatedApplicationsTotal = useAnimatedNumber(() => stats.value?.applications?.total, { duration: 560 })
const loading = ref(true)
const errorMessage = ref('')

async function load() {
  loading.value = true
  errorMessage.value = ''
  try {
    stats.value = await getAdminStatsApi()
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="list-row" style="margin-bottom: 24px; align-items: center;">
      <div>
        <h1 style="margin: 0 0 4px;">Thống kê hệ thống</h1>
        <p class="muted">Số liệu người dùng, tin tuyển dụng và đơn ứng tuyển</p>
      </div>
      <button class="btn btn-secondary btn-sm" type="button" :disabled="loading" @click="load">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="23 4 23 10 17 10" />
          <polyline points="1 20 1 14 7 14" />
          <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15" />
        </svg>
        <span>{{ loading ? 'Đang cập nhật...' : 'Làm mới' }}</span>
      </button>
    </div>

    <AlertMessage :message="errorMessage" />
    <LoadingState v-if="loading && !stats" />

    <template v-if="stats">
      <!-- 3 Compact Stat Cards -->
      <div class="stats-summary-grid">
        <div class="card stat-card">
          <div class="stat-label">Tổng người dùng</div>
          <div class="stat-number">{{ animatedUsersTotal ?? stats.users.total }}</div>
          <ul class="stat-list">
            <li><span>Ứng viên</span><span class="mono">{{ stats.users.candidates }}</span></li>
            <li><span>Nhà tuyển dụng</span><span class="mono">{{ stats.users.recruiters }}</span></li>
            <li><span>Quản trị viên</span><span class="mono">{{ stats.users.admins }}</span></li>
            <li><span>Đang bị khóa</span><span class="mono" style="color: var(--danger);">{{ stats.users.locked }}</span></li>
          </ul>
        </div>

        <div class="card stat-card">
          <div class="stat-label">Tin tuyển dụng</div>
          <div class="stat-number">{{ animatedJobsTotal ?? stats.jobs.total }}</div>
          <ul class="stat-list">
            <li><span>Đang mở tuyển</span><span class="mono" style="color: var(--success);">{{ stats.jobs.open }}</span></li>
            <li><span>Đã đóng</span><span class="mono">{{ stats.jobs.closed }}</span></li>
            <li><span>Bị ẩn</span><span class="mono" style="color: var(--danger);">{{ stats.jobs.hidden }}</span></li>
          </ul>
        </div>

        <div class="card stat-card">
          <div class="stat-label">Đơn ứng tuyển</div>
          <div class="stat-number" style="color: var(--accent);">{{ animatedApplicationsTotal ?? stats.applications.total }}</div>
          <ul class="stat-list">
            <li v-for="(count, status) in stats.applications.by_status" :key="status">
              <span>{{ APPLICATION_STATUS_LABELS[status] ?? status }}</span>
              <span class="mono">{{ count }}</span>
            </li>
          </ul>
        </div>
      </div>

      <!-- Hierarchical Chart Grid: 1 Primary Chart + 2 Secondary Compact Series -->
      <div class="stats-section-head">
        <h2>Biến động {{ stats.series.days }} ngày gần nhất</h2>
      </div>
      <div class="stats-charts-grid">
        <BarChart
          title="Đơn ứng tuyển nộp mới"
          :points="stats.series.applications"
          color="var(--accent)"
        />
        <div class="stats-secondary-charts">
          <BarChart
            title="Người dùng đăng ký mới"
            :points="stats.series.users"
            color="var(--text-secondary)"
            compact
          />
          <BarChart
            title="Tin tuyển dụng mới đăng"
            :points="stats.series.jobs"
            color="var(--text-tertiary)"
            compact
          />
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.stats-summary-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(260px, 100%), 1fr));
  gap: 16px;
  margin-bottom: 32px;
}

.stat-card {
  margin-bottom: 0;
  padding: 20px 24px;
}

.stat-label {
  font-size: 13px;
  color: var(--text-tertiary);
  margin-bottom: 8px;
}

.stats-section-head {
  margin-bottom: 16px;
}

.stats-section-head h2 {
  margin: 0;
}

.stats-charts-grid {
  display: grid;
  grid-template-columns: 1.6fr 1fr;
  gap: 16px;
  align-items: start;
}

.stats-secondary-charts {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

@media (max-width: 900px) {
  .stats-charts-grid {
    grid-template-columns: 1fr;
  }
}
</style>
