<script setup>
import { computed, ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { resolveApiAssetUrl } from '../api/http'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()

const isDark = ref(false)
const avatarError = ref(false)
const resolvedAvatar = computed(() => resolveApiAssetUrl(auth.user?.avatar))

watch(
  () => auth.user?.avatar,
  () => {
    avatarError.value = false
  }
)

onMounted(() => {
  const saved = localStorage.getItem('rai_theme')
  if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
    isDark.value = true
    document.documentElement.setAttribute('data-theme', 'dark')
  } else {
    document.documentElement.removeAttribute('data-theme')
  }
})

function toggleTheme() {
  isDark.value = !isDark.value
  if (isDark.value) {
    document.documentElement.setAttribute('data-theme', 'dark')
    localStorage.setItem('rai_theme', 'dark')
  } else {
    document.documentElement.removeAttribute('data-theme')
    localStorage.setItem('rai_theme', 'light')
  }
}

function logout() {
  auth.logout()
  router.push({ name: 'login' })
}

const userInitial = computed(() => {
  if (!auth.user?.name) return 'U'
  return auth.user.name.trim().charAt(0).toUpperCase()
})
</script>

<template>
  <header class="navbar">
    <div class="navbar-inner">
      <!-- Flat brand mark + wordmark -->
      <router-link to="/" class="brand">
        <span class="brand-mark" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <rect x="4" y="3" width="16" height="18" rx="2" />
            <line x1="8" y1="8" x2="16" y2="8" />
            <line x1="8" y1="12" x2="16" y2="12" />
            <line x1="8" y1="16" x2="12" y2="16" />
          </svg>
        </span>
        <span>Recruit</span>
        <span class="brand-badge">AI</span>
      </router-link>

      <!-- Navigation Links -->
      <nav class="nav-links">
        <router-link to="/jobs">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="11" cy="11" r="8" />
            <line x1="21" y1="21" x2="16.65" y2="16.65" />
          </svg>
          <span>Tìm việc làm</span>
        </router-link>

        <!-- Candidate Navigation -->
        <template v-if="auth.isLoggedIn && auth.role === 'candidate'">
          <router-link to="/dashboard">Tổng quan</router-link>
          <router-link to="/recommended-jobs">Gợi ý việc làm</router-link>
          <router-link to="/cvs">CV của tôi</router-link>
          <router-link to="/my-applications">Đã ứng tuyển</router-link>
        </template>

        <!-- Recruiter Navigation -->
        <template v-if="auth.isLoggedIn && auth.role === 'recruiter'">
          <router-link to="/recruiter/jobs">Tin tuyển dụng</router-link>
          <router-link to="/recruiter/company">Doanh nghiệp</router-link>
          <router-link to="/recruiter/matching">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
            </svg>
            <span>So khớp hồ sơ</span>
          </router-link>
        </template>

        <!-- Admin Navigation -->
        <template v-if="auth.isLoggedIn && auth.role === 'admin'">
          <router-link to="/admin/stats">Thống kê</router-link>
          <router-link to="/admin/users">Người dùng</router-link>
          <router-link to="/admin/jobs">Tin tuyển dụng</router-link>
          <router-link to="/admin/recruiters">Nhà tuyển dụng</router-link>
        </template>

        <div class="nav-divider"></div>

        <!-- Theme Toggle -->
        <button
          type="button"
          class="btn btn-secondary btn-sm theme-toggle-btn"
          :title="isDark ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối'"
          :aria-label="isDark ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối'"
          @click="toggleTheme"
        >
          <svg v-if="!isDark" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
          </svg>
          <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="5" />
            <line x1="12" y1="1" x2="12" y2="3" />
            <line x1="12" y1="21" x2="12" y2="23" />
            <line x1="4.22" y1="4.22" x2="5.64" y2="5.64" />
            <line x1="18.36" y1="18.36" x2="19.78" y2="19.78" />
            <line x1="1" y1="12" x2="3" y2="12" />
            <line x1="21" y1="12" x2="23" y2="12" />
            <line x1="4.22" y1="19.78" x2="5.64" y2="18.36" />
            <line x1="18.36" y1="5.64" x2="19.78" y2="4.22" />
          </svg>
        </button>

        <!-- Authenticated State -->
        <template v-if="auth.isLoggedIn">
          <router-link
            to="/profile"
            class="user-circle-btn"
            :title="`Hồ sơ: ${auth.user.name}`"
            :aria-label="`Hồ sơ: ${auth.user.name}`"
          >
            <div class="user-avatar-circle">
              <img
                v-if="resolvedAvatar && !avatarError"
                :src="resolvedAvatar"
                :alt="auth.user.name"
                class="user-avatar-img"
                @error="avatarError = true"
              />
              <span v-else>{{ userInitial }}</span>
            </div>
          </router-link>

          <button class="btn btn-secondary btn-sm" type="button" @click="logout" title="Đăng xuất">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
              <polyline points="16 17 21 12 16 7" />
              <line x1="21" y1="12" x2="9" y2="12" />
            </svg>
            <span>Đăng xuất</span>
          </button>
        </template>

        <!-- Guest State: quiet link + primary button -->
        <template v-else>
          <router-link to="/login" class="nav-login-link">Đăng nhập</router-link>
          <router-link to="/register" class="btn btn-sm">Đăng ký</router-link>
        </template>
      </nav>
    </div>
  </header>
</template>

<style scoped>
.theme-toggle-btn {
  width: 32px;
  min-width: 32px;
  padding: 0;
}

.nav-login-link {
  color: var(--text-secondary);
  font-weight: 500;
}
</style>
