<script setup>
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'
import PasswordInput from '../components/PasswordInput.vue'
import SocialAuthButtons from '../components/SocialAuthButtons.vue'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({ email: '', password: '' })
const loading = ref(false)
const error = ref({ message: '', fields: {} })

const expired = route.query.expired === '1'
const locked = route.query.locked === '1'

async function submit() {
  loading.value = true
  error.value = { message: '', fields: {} }
  try {
    await auth.login({ email: form.email.trim(), password: form.password })
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    router.push(redirect)
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="auth-shell">
    <div class="card auth-card">
      <div class="auth-header">
        <h1>Đăng nhập</h1>
        <p class="muted">Truy cập tài khoản Recruit AI để quản lý hồ sơ và tin tuyển dụng</p>
      </div>

      <AlertMessage v-if="expired && !error.message" type="info" message="Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại." />
      <AlertMessage v-if="locked && !error.message" message="Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên." />
      <AlertMessage :message="error.message" />

      <SocialAuthButtons @error="(e) => (error = e)" />

      <form @submit.prevent="submit" novalidate>
        <div class="form-group">
          <label for="email">Email</label>
          <input
            id="email"
            v-model="form.email"
            type="email"
            placeholder="name@example.com"
            autocomplete="email"
            :class="{ invalid: error.fields.email }"
          />
          <div v-if="error.fields.email" class="field-error">{{ error.fields.email }}</div>
        </div>

        <div class="form-group" style="margin-bottom: 20px;">
          <label for="password">Mật khẩu</label>
          <PasswordInput
            id="password"
            v-model="form.password"
            placeholder="Nhập mật khẩu"
            autocomplete="current-password"
            :invalid="Boolean(error.fields.password)"
          />
          <div v-if="error.fields.password" class="field-error">{{ error.fields.password }}</div>
        </div>

        <button class="btn btn-block" type="submit" :disabled="loading" style="min-height: 40px;">
          <svg v-if="loading" width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
            <circle cx="12" cy="12" r="10" stroke-width="2.5" stroke-opacity="0.3" />
            <path d="M12 2a10 10 0 0 1 10 10" stroke-width="2.5" />
          </svg>
          <span>{{ loading ? 'Đang đăng nhập...' : 'Đăng nhập' }}</span>
        </button>
      </form>

      <div class="auth-footer">
        <p class="muted">
          Chưa có tài khoản?
          <router-link to="/register">Đăng ký ứng viên</router-link>
        </p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.auth-shell {
  max-width: 440px;
  width: 100%;
  margin: 40px auto;
}

.auth-card {
  padding: 32px;
  border-radius: 16px;
}

.auth-header {
  margin-bottom: 24px;
}

.auth-header h1 {
  margin-bottom: 8px;
  font-size: 24px;
}

.auth-footer {
  text-align: center;
  margin-top: 24px;
  padding-top: 16px;
  border-top: 1px solid var(--border-subtle);
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
