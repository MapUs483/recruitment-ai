<script setup>
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'
import PasswordInput from '../components/PasswordInput.vue'
import SocialAuthButtons from '../components/SocialAuthButtons.vue'

const auth = useAuthStore()
const router = useRouter()

const form = reactive({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  phone: '',
  address: '',
})
const loading = ref(false)
const error = ref({ message: '', fields: {} })

async function submit() {
  loading.value = true
  error.value = { message: '', fields: {} }
  try {
    await auth.register({
      name: form.name.trim(),
      email: form.email.trim(),
      password: form.password,
      password_confirmation: form.password_confirmation,
      phone: form.phone.trim() || null,
      address: form.address.trim() || null,
    })
    router.push({ name: 'dashboard' })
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
        <h1>Tạo tài khoản ứng viên</h1>
        <p class="muted">Lưu trữ CV, phân tích kỹ năng và theo dõi đơn ứng tuyển</p>
      </div>

      <AlertMessage :message="error.message" />

      <SocialAuthButtons @error="(e) => (error = e)" />

      <form @submit.prevent="submit" novalidate>
        <div class="form-group">
          <label for="name">Họ và tên <span style="color: var(--danger)">*</span></label>
          <input
            id="name"
            v-model="form.name"
            type="text"
            placeholder="Nguyễn Văn An"
            autocomplete="name"
            :class="{ invalid: error.fields.name }"
          />
          <div v-if="error.fields.name" class="field-error">{{ error.fields.name }}</div>
        </div>

        <div class="form-group">
          <label for="email">Email <span style="color: var(--danger)">*</span></label>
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

        <div class="form-row">
          <div class="form-group">
            <label for="password">Mật khẩu <span style="color: var(--danger)">*</span></label>
            <PasswordInput
              id="password"
              v-model="form.password"
              placeholder="Tối thiểu 8 ký tự"
              autocomplete="new-password"
              :invalid="Boolean(error.fields.password)"
            />
            <div v-if="error.fields.password" class="field-error">{{ error.fields.password }}</div>
          </div>

          <div class="form-group">
            <label for="password_confirmation">Xác nhận mật khẩu <span style="color: var(--danger)">*</span></label>
            <PasswordInput
              id="password_confirmation"
              v-model="form.password_confirmation"
              placeholder="Nhập lại mật khẩu"
              autocomplete="new-password"
            />
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label for="phone">Số điện thoại</label>
            <input
              id="phone"
              v-model="form.phone"
              type="text"
              placeholder="0912 345 678"
              autocomplete="tel"
              :class="{ invalid: error.fields.phone }"
            />
            <div v-if="error.fields.phone" class="field-error">{{ error.fields.phone }}</div>
          </div>

          <div class="form-group">
            <label for="address">Tỉnh / Thành phố</label>
            <input
              id="address"
              v-model="form.address"
              type="text"
              placeholder="Hà Nội, TP.HCM"
              autocomplete="street-address"
              :class="{ invalid: error.fields.address }"
            />
            <div v-if="error.fields.address" class="field-error">{{ error.fields.address }}</div>
          </div>
        </div>

        <button class="btn btn-block" type="submit" :disabled="loading" style="min-height: 40px; margin-top: 8px;">
          <svg v-if="loading" width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
            <circle cx="12" cy="12" r="10" stroke-width="2.5" stroke-opacity="0.3" />
            <path d="M12 2a10 10 0 0 1 10 10" stroke-width="2.5" />
          </svg>
          <span>{{ loading ? 'Đang tạo tài khoản...' : 'Đăng ký' }}</span>
        </button>
      </form>

      <div class="auth-footer">
        <p class="muted">
          Đã có tài khoản?
          <router-link to="/login">Đăng nhập</router-link>
        </p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.auth-shell {
  max-width: 520px;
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
