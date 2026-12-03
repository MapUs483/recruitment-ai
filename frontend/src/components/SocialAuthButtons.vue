<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { configureSocialProviderApi, getSocialRedirectApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'

const emit = defineEmits(['error'])

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const loadingProvider = ref('')
const activeProvider = ref(null)
const modalView = ref('accounts') // 'accounts' | 'custom' | 'config'
const modalLoading = ref(false)
const modalError = ref('')

const customAccount = reactive({
  name: '',
  email: '',
})

const oauthConfig = reactive({
  client_id: '',
  client_secret: '',
})

const providerConfigs = {
  google: {
    id: 'google',
    label: 'Google',
    domain: 'gmail.com',
    devPortalUrl: 'https://console.cloud.google.com/apis/credentials',
    callbackUrl: 'http://127.0.0.1:8000/api/auth/google/callback',
    demoAccounts: [
      { name: 'Nguyễn Minh Anh', email: 'minhanh.google@gmail.com' },
      { name: 'Trần Hoàng Nam', email: 'hoangnam.dev@gmail.com' },
    ],
  },
  facebook: {
    id: 'facebook',
    label: 'Facebook',
    domain: 'facebook.com',
    devPortalUrl: 'https://developers.facebook.com/apps',
    callbackUrl: 'http://127.0.0.1:8000/api/auth/facebook/callback',
    demoAccounts: [
      { name: 'Lê Thu Hà', email: 'thuha.fb@gmail.com' },
      { name: 'Phạm Quốc Bảo', email: 'quocbao.fb@gmail.com' },
    ],
  },
  github: {
    id: 'github',
    label: 'GitHub',
    domain: 'github.com',
    devPortalUrl: 'https://github.com/settings/applications/new',
    callbackUrl: 'http://127.0.0.1:8000/api/auth/github/callback',
    demoAccounts: [
      { name: 'Võ Tuấn Kiệt', email: 'tuankiet.git@users.noreply.github.com' },
      { name: 'Đặng Khánh Linh', email: 'khanhlinh.coder@gmail.com' },
    ],
  },
}

const currentProviderConfig = computed(() =>
  activeProvider.value ? providerConfigs[activeProvider.value] : null
)

onMounted(() => {
  const oauthToken = route.query.oauth_token
  const oauthUser = route.query.oauth_user
  const oauthError = route.query.oauth_error

  if (typeof oauthError === 'string' && oauthError) {
    emit('error', { message: oauthError, fields: {} })
  }

  if (typeof oauthToken === 'string' && typeof oauthUser === 'string') {
    try {
      const parsedUser = JSON.parse(atob(oauthUser))
      auth.setSession(oauthToken, parsedUser)
      const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
      router.replace(redirect)
    } catch {
      emit('error', { message: 'Không thể đọc thông tin đăng nhập mạng xã hội', fields: {} })
    }
  }
})

async function handleProviderClick(provider) {
  if (loadingProvider.value) return
  loadingProvider.value = provider
  emit('error', { message: '', fields: {} })

  try {
    const res = await getSocialRedirectApi(provider)
    if (res.mode === 'oauth' && res.url) {
      window.location.href = res.url
      return
    }
    openAccountModal(provider)
  } catch (e) {
    emit('error', parseApiError(e))
  } finally {
    loadingProvider.value = ''
  }
}

function openAccountModal(provider) {
  activeProvider.value = provider
  modalView.value = 'accounts'
  modalError.value = ''
  customAccount.name = ''
  customAccount.email = ''
  oauthConfig.client_id = ''
  oauthConfig.client_secret = ''
}

function closeModal() {
  if (modalLoading.value) return
  activeProvider.value = null
  modalView.value = 'accounts'
  modalError.value = ''
}

async function loginWithAccount(account) {
  if (!activeProvider.value || modalLoading.value) return
  modalLoading.value = true
  modalError.value = ''

  try {
    await auth.socialLogin(activeProvider.value, {
      name: account.name.trim(),
      email: account.email.trim(),
    })
    activeProvider.value = null
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    router.push(redirect)
  } catch (e) {
    const parsed = parseApiError(e)
    modalError.value = parsed.message || 'Đăng nhập không thành công'
  } finally {
    modalLoading.value = false
  }
}

function submitCustomAccount() {
  if (!customAccount.name.trim() || !customAccount.email.trim()) {
    modalError.value = 'Vui lòng nhập đầy đủ họ tên và địa chỉ email'
    return
  }
  loginWithAccount({
    name: customAccount.name,
    email: customAccount.email,
  })
}

async function submitOAuthConfig() {
  if (!activeProvider.value || modalLoading.value) return
  if (!oauthConfig.client_id.trim() || !oauthConfig.client_secret.trim()) {
    modalError.value = 'Vui lòng nhập đầy đủ Client ID và Client Secret'
    return
  }

  modalLoading.value = true
  modalError.value = ''

  try {
    const res = await configureSocialProviderApi(activeProvider.value, {
      client_id: oauthConfig.client_id.trim(),
      client_secret: oauthConfig.client_secret.trim(),
    })
    if (res.mode === 'oauth' && res.url) {
      window.location.href = res.url
    }
  } catch (e) {
    const parsed = parseApiError(e)
    modalError.value = parsed.message || 'Không thể lưu cấu hình OAuth'
  } finally {
    modalLoading.value = false
  }
}
</script>

<template>
  <div class="social-auth-wrapper">
    <div class="social-btn-row" role="group" aria-label="Đăng nhập bằng mạng xã hội">
      <!-- Google -->
      <button
        type="button"
        class="social-btn"
        :disabled="Boolean(loadingProvider)"
        title="Tiếp tục với Google"
        aria-label="Tiếp tục với Google"
        @click="handleProviderClick('google')"
      >
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
          <path fill="#EA4335" d="M12 5c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 1.79 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84C6.71 7.31 9.14 5 12 5z" />
          <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58l3.76 2.92c2.2-2.03 3.66-5.02 3.66-8.74z" />
          <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09L2.18 7.07C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z" />
          <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.76-2.92c-.98.66-2.23 1.06-3.52 1.06-2.86 0-5.29-2.31-6.16-5.39l-3.66 2.84C3.99 20.53 7.7 23 12 23z" />
        </svg>
      </button>

      <!-- Facebook -->
      <button
        type="button"
        class="social-btn"
        :disabled="Boolean(loadingProvider)"
        title="Tiếp tục với Facebook"
        aria-label="Tiếp tục với Facebook"
        @click="handleProviderClick('facebook')"
      >
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
          <path fill="#1877F2" d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
        </svg>
      </button>

      <!-- GitHub -->
      <button
        type="button"
        class="social-btn"
        :disabled="Boolean(loadingProvider)"
        title="Tiếp tục với GitHub"
        aria-label="Tiếp tục với GitHub"
        @click="handleProviderClick('github')"
      >
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
          <path fill="currentColor" d="M12 .5C5.65.5.5 5.65.5 12c0 5.09 3.29 9.4 7.86 10.92.58.11.79-.25.79-.56 0-.28-.01-1.02-.02-2-3.2.7-3.88-1.54-3.88-1.54-.52-1.33-1.28-1.68-1.28-1.68-1.05-.71.08-.7.08-.7 1.16.08 1.77 1.19 1.77 1.19 1.03 1.76 2.7 1.25 3.36.96.1-.75.4-1.25.73-1.54-2.55-.29-5.23-1.28-5.23-5.68 0-1.26.45-2.28 1.18-3.09-.12-.29-.51-1.46.11-3.05 0 0 .97-.31 3.17 1.18a11.05 11.05 0 0 1 5.78 0c2.2-1.49 3.16-1.18 3.16-1.18.63 1.59.24 2.76.12 3.05.74.81 1.18 1.83 1.18 3.09 0 4.41-2.69 5.38-5.25 5.67.41.36.78 1.06.78 2.14 0 1.55-.01 2.79-.01 3.17 0 .31.21.68.8.56A11.51 11.51 0 0 0 23.5 12C23.5 5.65 18.35.5 12 .5z" />
        </svg>
      </button>
    </div>

    <div class="social-divider">
      <span>hoặc</span>
    </div>

    <!-- Modal chọn tài khoản / Cấu hình OAuth2 -->
    <div v-if="currentProviderConfig" class="oauth-modal-backdrop" @click.self="closeModal">
      <div class="oauth-modal" role="dialog" aria-modal="true">
        <div class="oauth-modal-header">
          <h3 class="oauth-modal-title">
            {{ modalView === 'config' ? `Cấu hình ${currentProviderConfig.label} OAuth2` : `Chọn tài khoản ${currentProviderConfig.label}` }}
          </h3>
          <p class="oauth-modal-subtitle">Tiếp tục với Recruit AI</p>
        </div>

        <div v-if="modalError" class="oauth-modal-error">
          {{ modalError }}
        </div>

        <!-- View 1: Chọn nhanh tài khoản -->
        <div v-if="modalView === 'accounts'" class="oauth-account-list">
          <button
            v-for="acc in currentProviderConfig.demoAccounts"
            :key="acc.email"
            type="button"
            class="oauth-account-item"
            :disabled="modalLoading"
            @click="loginWithAccount(acc)"
          >
            <div class="oauth-avatar">{{ acc.name.charAt(0).toUpperCase() }}</div>
            <div class="oauth-account-info">
              <div class="oauth-account-name">{{ acc.name }}</div>
              <div class="oauth-account-email">{{ acc.email }}</div>
            </div>
          </button>

          <button
            type="button"
            class="oauth-account-item"
            :disabled="modalLoading"
            @click="modalView = 'custom'; modalError = ''"
          >
            <div class="oauth-avatar oauth-avatar-muted">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19" />
                <line x1="5" y1="12" x2="19" y2="12" />
              </svg>
            </div>
            <div class="oauth-account-info">
              <div class="oauth-account-name">Sử dụng tài khoản khác</div>
              <div class="oauth-account-email">Nhập email {{ currentProviderConfig.label }} bất kỳ</div>
            </div>
          </button>

          <button
            type="button"
            class="oauth-account-item"
            :disabled="modalLoading"
            @click="modalView = 'config'; modalError = ''"
          >
            <div class="oauth-avatar oauth-avatar-muted">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3" />
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
              </svg>
            </div>
            <div class="oauth-account-info">
              <div class="oauth-account-name">Kết nối OAuth2 thực tế ({{ currentProviderConfig.label }})</div>
              <div class="oauth-account-email">Điền Client ID &amp; Secret cho môi trường này</div>
            </div>
          </button>
        </div>

        <!-- View 2: Nhập email bất kỳ -->
        <form v-else-if="modalView === 'custom'" @submit.prevent="submitCustomAccount" novalidate>
          <div class="form-group">
            <label>Họ và tên hiển thị</label>
            <input v-model="customAccount.name" type="text" placeholder="Nguyễn Văn An" required />
          </div>
          <div class="form-group">
            <label>Email {{ currentProviderConfig.label }}</label>
            <input v-model="customAccount.email" type="email" :placeholder="`name@${currentProviderConfig.domain}`" required />
          </div>
          <div style="display: flex; gap: 8px;">
            <button
              type="button"
              class="btn btn-secondary"
              style="flex: 1;"
              :disabled="modalLoading"
              @click="modalView = 'accounts'; modalError = ''"
            >
              Quay lại
            </button>
            <button type="submit" class="btn" style="flex: 1;" :disabled="modalLoading">
              {{ modalLoading ? 'Đang xử lý...' : 'Tiếp tục' }}
            </button>
          </div>
        </form>

        <!-- View 3: Cấu hình OAuth2 thật -->
        <form v-else @submit.prevent="submitOAuthConfig" novalidate>
          <div class="oauth-config-hint">
            <div>1. Mở <a :href="currentProviderConfig.devPortalUrl" target="_blank" rel="noopener">{{ currentProviderConfig.label }} Developer Console</a></div>
            <div>2. Callback URL: <code class="mono">{{ currentProviderConfig.callbackUrl }}</code></div>
            <div>3. Dán Client ID &amp; Secret để lưu vào <code class="mono">backend/.env</code></div>
          </div>
          <div class="form-group">
            <label>{{ currentProviderConfig.label }} Client ID</label>
            <input v-model="oauthConfig.client_id" type="text" placeholder="Client ID" required />
          </div>
          <div class="form-group">
            <label>{{ currentProviderConfig.label }} Client Secret</label>
            <input v-model="oauthConfig.client_secret" type="password" placeholder="Client Secret" required />
          </div>
          <div style="display: flex; gap: 8px;">
            <button
              type="button"
              class="btn btn-secondary"
              style="flex: 1;"
              :disabled="modalLoading"
              @click="modalView = 'accounts'; modalError = ''"
            >
              Quay lại
            </button>
            <button type="submit" class="btn" style="flex: 1.4;" :disabled="modalLoading">
              {{ modalLoading ? 'Đang lưu...' : `Lưu &amp; Mở ${currentProviderConfig.label}` }}
            </button>
          </div>
        </form>

        <div class="oauth-modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" :disabled="modalLoading" @click="closeModal">
            Đóng
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.social-auth-wrapper {
  margin-bottom: 16px;
}

.social-btn-row {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
}

.social-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 40px;
  background: var(--bg-surface);
  color: var(--text-primary);
  border: 1px solid var(--border-default);
  border-radius: 8px;
  cursor: pointer;
  padding: 0;
  transition: background-color 150ms cubic-bezier(0.22, 1, 0.36, 1), border-color 150ms cubic-bezier(0.22, 1, 0.36, 1), transform 150ms cubic-bezier(0.22, 1, 0.36, 1);
}

.social-btn:hover:not(:disabled) {
  background: var(--bg-subtle);
  border-color: var(--text-tertiary);
}

.social-btn:active:not(:disabled) {
  transform: scale(0.98);
}

.social-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.social-divider {
  display: flex;
  align-items: center;
  text-align: center;
  margin: 16px 0;
  color: var(--text-tertiary);
  font-size: 13px;
}

.social-divider::before,
.social-divider::after {
  content: '';
  flex: 1;
  border-bottom: 1px solid var(--border-default);
}

.social-divider span {
  padding: 0 12px;
}

.oauth-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(20, 20, 21, 0.55);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  padding: 16px;
}

.oauth-modal {
  width: 100%;
  max-width: 420px;
  background: var(--bg-surface);
  border-radius: 16px;
  padding: 24px;
  box-shadow: var(--shadow-lg);
  border: 1px solid var(--border-default);
}

.oauth-modal-header {
  margin-bottom: 16px;
}

.oauth-modal-title {
  margin: 0 0 4px;
  font-size: 18px;
  font-weight: 500;
  color: var(--text-primary);
}

.oauth-modal-subtitle {
  margin: 0;
  font-size: 13px;
  color: var(--text-tertiary);
}

.oauth-modal-error {
  background: var(--danger-bg);
  color: var(--danger);
  border: 1px solid var(--danger-border);
  border-radius: 8px;
  padding: 8px 12px;
  font-size: 13px;
  margin-bottom: 12px;
}

.oauth-config-hint {
  background: var(--bg-subtle);
  border: 1px solid var(--border-default);
  border-radius: 8px;
  padding: 12px;
  font-size: 12px;
  color: var(--text-secondary);
  line-height: 1.6;
  margin-bottom: 16px;
}

.oauth-config-hint code {
  background: var(--bg-muted);
  padding: 2px 4px;
  border-radius: 4px;
  word-break: break-all;
}

.oauth-account-list {
  display: flex;
  flex-direction: column;
  border-top: 1px solid var(--border-subtle);
  border-bottom: 1px solid var(--border-subtle);
}

.oauth-account-item {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 12px 8px;
  background: transparent;
  border: none;
  border-bottom: 1px solid var(--border-subtle);
  text-align: left;
  cursor: pointer;
  border-radius: 8px;
  transition: background-color 150ms cubic-bezier(0.22, 1, 0.36, 1);
}

.oauth-account-item:last-child {
  border-bottom: none;
}

.oauth-account-item:hover:not(:disabled) {
  background: var(--bg-subtle);
}

.oauth-avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: var(--accent);
  color: #ffffff;
  font-weight: 500;
  font-size: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.oauth-avatar-muted {
  background: var(--bg-subtle);
  color: var(--text-secondary);
  border: 1px solid var(--border-default);
}

.oauth-account-info {
  overflow: hidden;
}

.oauth-account-name {
  font-size: 14px;
  font-weight: 500;
  color: var(--text-primary);
}

.oauth-account-email {
  font-size: 12px;
  color: var(--text-tertiary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.oauth-modal-footer {
  margin-top: 16px;
  display: flex;
  justify-content: flex-end;
}
</style>
