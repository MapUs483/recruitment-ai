<script setup>
import { onMounted, ref } from 'vue'
import { useAuthStore } from '../stores/auth'
import { getCvsApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import { useAnimatedNumber } from '../composables/useAnimatedNumber'
import AlertMessage from '../components/AlertMessage.vue'

const auth = useAuthStore()
const cvCount = ref(null)
const animatedCvCount = useAnimatedNumber(() => cvCount.value, { duration: 480 })
const errorMessage = ref('')

onMounted(async () => {
  try {
    const cvs = await getCvsApi()
    cvCount.value = cvs.length
  } catch (e) {
    errorMessage.value = parseApiError(e).message
  }
})
</script>

<template>
  <div>
    <!-- Workspace Header -->
    <div class="dashboard-head">
      <div>
        <div class="dashboard-kicker mono">Không gian ứng viên · {{ auth.user.name }}</div>
        <h1>Tổng quan hồ sơ</h1>
        <p class="muted">Chuẩn bị CV có cấu trúc, đối chiếu mức độ phù hợp và theo dõi trạng thái ứng tuyển</p>
      </div>

      <div class="dashboard-status-card">
        <div class="dashboard-status-label">CV đã lưu</div>
        <div class="dashboard-status-row">
          <span class="status-dot ok"></span>
          <span v-if="cvCount === null && !errorMessage" class="muted">Đang kiểm tra...</span>
          <span v-else-if="cvCount === 0" class="muted">Chưa có CV nào</span>
          <span v-else class="dashboard-status-count mono">{{ animatedCvCount ?? cvCount }}</span>
        </div>
        <router-link to="/cvs/upload" class="btn btn-sm" style="margin-top: 12px;">
          Tải file CV lên
        </router-link>
      </div>
    </div>

    <AlertMessage :message="errorMessage" />

    <!-- Asymmetric Action Layout: Primary AI Workflow + 4 Supporting Tools -->
    <div class="dashboard-layout">
      <!-- Primary Featured Card -->
      <div class="card dashboard-primary-card">
        <div>
          <div class="tool-icon">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
            </svg>
          </div>
          <h2>Gợi ý việc làm &amp; Chấm điểm phù hợp</h2>
          <p class="muted">
            Đối chiếu CV của bạn với các tin đang tuyển theo kỹ năng, kinh nghiệm và học vấn kèm bằng chứng chi tiết
          </p>
        </div>
        <div class="actions" style="margin-top: 20px;">
          <router-link to="/recommended-jobs" class="btn btn-sm">Xem việc làm gợi ý</router-link>
          <router-link to="/jobs" class="btn btn-secondary btn-sm">Tìm kiếm thủ công</router-link>
        </div>
      </div>

      <!-- Secondary Workspace Grid -->
      <div class="dashboard-secondary-grid">
        <div class="card dashboard-tool-card">
          <div>
            <div class="tool-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
              </svg>
            </div>
            <h3>Tạo CV trực tuyến</h3>
            <p class="muted">Soạn thảo kỹ năng, kinh nghiệm và học vấn theo mẫu chuẩn</p>
          </div>
          <router-link to="/cvs/create" class="tool-link">Bắt đầu tạo CV</router-link>
        </div>

        <div class="card dashboard-tool-card">
          <div>
            <div class="tool-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z" />
              </svg>
            </div>
            <h3>Danh sách CV</h3>
            <p class="muted">Xem lại các phiên bản CV, trạng thái trích xuất AI và chỉnh sửa</p>
          </div>
          <router-link to="/cvs" class="tool-link">Quản lý CV</router-link>
        </div>

        <div class="card dashboard-tool-card">
          <div>
            <div class="tool-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="20 6 9 17 4 12" />
              </svg>
            </div>
            <h3>Đơn đã ứng tuyển</h3>
            <p class="muted">Theo dõi trạng thái xét duyệt hồ sơ từ nhà tuyển dụng</p>
          </div>
          <router-link to="/my-applications" class="tool-link">Xem trạng thái</router-link>
        </div>

        <div class="card dashboard-tool-card">
          <div>
            <div class="tool-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
              </svg>
            </div>
            <h3>Hồ sơ cá nhân</h3>
            <p class="muted">Cập nhật ảnh đại diện, số điện thoại và khu vực liên hệ</p>
          </div>
          <router-link to="/profile" class="tool-link">Mở hồ sơ</router-link>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.dashboard-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 24px;
  flex-wrap: wrap;
  padding-bottom: 24px;
  margin-bottom: 24px;
  border-bottom: 1px solid var(--border-default);
}

.dashboard-kicker {
  font-size: 12px;
  color: var(--text-tertiary);
  margin-bottom: 8px;
}

.dashboard-head h1 {
  margin-bottom: 8px;
}

.dashboard-status-card {
  min-width: 200px;
  padding: 16px 20px;
  background: var(--bg-surface);
  border: 1px solid var(--border-default);
  border-radius: 12px;
}

.dashboard-status-label {
  font-size: 13px;
  color: var(--text-tertiary);
  margin-bottom: 4px;
}

.dashboard-status-row {
  display: flex;
  align-items: center;
  gap: 8px;
}

.dashboard-status-count {
  font-size: 28px;
  font-weight: 500;
  line-height: 1;
  color: var(--text-primary);
}

.dashboard-layout {
  display: grid;
  grid-template-columns: 1fr 1.6fr;
  gap: 16px;
  align-items: stretch;
}

.dashboard-primary-card {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  margin-bottom: 0;
  border-left: 3px solid var(--accent);
}

.dashboard-primary-card h2 {
  margin-bottom: 8px;
}

.dashboard-secondary-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 16px;
}

.dashboard-tool-card {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  margin-bottom: 0;
  padding: 20px;
}

.dashboard-tool-card h3 {
  margin-bottom: 4px;
}

.tool-icon {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: var(--bg-subtle);
  border: 1px solid var(--border-subtle);
  color: var(--text-secondary);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 12px;
}

.tool-link {
  display: inline-flex;
  align-items: center;
  margin-top: 16px;
  font-size: 14px;
  font-weight: 500;
}

@media (max-width: 900px) {
  .dashboard-layout {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 560px) {
  .dashboard-secondary-grid {
    grid-template-columns: 1fr;
  }
}
</style>
