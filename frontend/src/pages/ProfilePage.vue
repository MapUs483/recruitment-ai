<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { deleteAvatarApi, getProfileApi, updateProfileApi, uploadAvatarApi } from '../api/endpoints'
import { resolveApiAssetUrl } from '../api/http'
import { useAuthStore } from '../stores/auth'
import { parseApiError } from '../utils/errors'
import { ROLE_LABEL } from '../utils/display'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const auth = useAuthStore()

const loading = ref(true)
const saving = ref(false)
const avatarUpdating = ref(false)
const avatarError = ref(false)
const avatarInputRef = ref(null)
const email = ref('')
const avatarUrl = ref(null)
const resolvedAvatarUrl = computed(() => resolveApiAssetUrl(avatarUrl.value))
const company = ref(null)
const approved = ref(null)
const form = reactive({ name: '', phone: '', address: '' })
const error = ref({ message: '', fields: {} })
const success = ref('')

const avatarInitial = computed(() => {
  return form.name ? form.name.trim().charAt(0).toUpperCase() : 'U'
})

onMounted(async () => {
  try {
    const data = await getProfileApi()
    email.value = data.email
    avatarUrl.value = data.avatar || null
    form.name = data.name || ''
    form.phone = data.phone || ''
    form.address = data.address || ''
    company.value = data.company || null
    approved.value = data.approved ?? null
    auth.updateUser({ name: data.name, avatar: data.avatar || null })
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    loading.value = false
  }
})

function openAvatarPicker() {
  if (avatarUpdating.value) return
  avatarInputRef.value?.click()
}

async function onAvatarSelected(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return

  error.value = { message: '', fields: {} }
  success.value = ''

  const allowedTypes = ['image/jpeg', 'image/png', 'image/webp']
  if (!allowedTypes.includes(file.type)) {
    error.value = { message: 'Chỉ hỗ trợ ảnh định dạng JPG, JPEG, PNG hoặc WebP.', fields: {} }
    return
  }
  if (file.size > 2 * 1024 * 1024) {
    error.value = { message: 'Kích thước ảnh không được vượt quá 2 MB.', fields: {} }
    return
  }

  avatarUpdating.value = true
  try {
    const formData = new FormData()
    formData.append('avatar', file)
    const data = await uploadAvatarApi(formData)
    avatarError.value = false
    avatarUrl.value = data.avatar || null
    auth.updateUser({ avatar: data.avatar || null })
    success.value = data.message || 'Cập nhật ảnh đại diện thành công.'
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    avatarUpdating.value = false
  }
}

async function removeAvatar() {
  if (!avatarUrl.value || avatarUpdating.value) return
  avatarUpdating.value = true
  error.value = { message: '', fields: {} }
  success.value = ''
  try {
    const data = await deleteAvatarApi()
    avatarError.value = false
    avatarUrl.value = null
    auth.updateUser({ avatar: null })
    success.value = data.message || 'Đã xóa ảnh đại diện.'
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    avatarUpdating.value = false
  }
}

async function submit() {
  saving.value = true
  success.value = ''
  error.value = { message: '', fields: {} }
  try {
    const payload =
      auth.role === 'candidate'
        ? {
            name: form.name.trim(),
            phone: form.phone.trim() || null,
            address: form.address.trim() || null,
          }
        : {
            name: form.name.trim(),
          }
    const data = await updateProfileApi(payload)
    company.value = data.company || company.value
    approved.value = data.approved ?? approved.value
    auth.updateUser({ name: data.name, avatar: data.avatar ?? avatarUrl.value })
    success.value = data.message || 'Cập nhật thông tin cá nhân thành công.'
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div style="max-width: 960px; margin: 0 auto;">
    <LoadingState v-if="loading" />

    <div v-else>
      <!-- Clean Editorial Profile Header Card -->
      <div class="card profile-header-card">
        <div class="profile-cover"></div>

        <div class="profile-summary-bar">
          <div style="display: flex; align-items: center; gap: 20px; flex-wrap: wrap; min-width: 0; max-width: 100%;">
            <div class="profile-avatar-wrapper">
              <div class="profile-avatar-circle">
                <img
                  v-if="resolvedAvatarUrl && !avatarError"
                  :src="resolvedAvatarUrl"
                  :alt="form.name || 'Ảnh đại diện'"
                  style="width: 100%; height: 100%; object-fit: cover; display: block;"
                  @error="avatarError = true"
                />
                <span v-else>{{ avatarInitial }}</span>
              </div>

              <input
                ref="avatarInputRef"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                style="display: none;"
                @change="onAvatarSelected"
              />

              <button
                type="button"
                class="avatar-camera-btn"
                :disabled="avatarUpdating"
                title="Đổi ảnh đại diện"
                aria-label="Đổi ảnh đại diện"
                @click="openAvatarPicker"
              >
                <svg v-if="!avatarUpdating" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z" />
                  <circle cx="12" cy="13" r="4" />
                </svg>
                <svg v-else width="14" height="14" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
                  <circle cx="12" cy="12" r="10" stroke-width="2.5" stroke-opacity="0.3" />
                  <path d="M12 2a10 10 0 0 1 10 10" stroke-width="2.5" />
                </svg>
              </button>
            </div>

            <div style="min-width: 0;">
              <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px; flex-wrap: wrap;">
                <h1 style="margin: 0; font-size: 22px; font-weight: 500; color: var(--text-primary); line-height: 1.25;">
                  {{ form.name || 'Người dùng hệ thống' }}
                </h1>
                <span
                  v-if="auth.role === 'recruiter'"
                  :class="approved ? 'badge badge-green' : 'badge badge-yellow'"
                >
                  {{ approved ? 'Đã duyệt NTD' : 'Chờ duyệt' }}
                </span>
                <span v-else class="badge badge-green">Đã xác thực</span>
              </div>
              <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap; font-size: 14px; color: var(--text-secondary);">
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" /><polyline points="22,6 12,13 2,6" /></svg>
                  {{ email }}
                </span>
                <span v-if="auth.role === 'candidate' && form.phone" class="mono" style="display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" /></svg>
                  {{ form.phone }}
                </span>
                <span v-if="auth.role === 'recruiter' && company?.name" style="display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" /><path d="M9 22V12h6v10" /></svg>
                  {{ company.name }}
                </span>
                <span v-if="ROLE_LABEL[auth.role]" class="badge badge-blue">
                  {{ ROLE_LABEL[auth.role] }}
                </span>
              </div>
            </div>
          </div>

          <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <template v-if="auth.role === 'candidate'">
              <router-link :to="{ name: 'cvs' }" class="btn btn-secondary btn-sm">Quản lý CV</router-link>
              <router-link :to="{ name: 'my-applications' }" class="btn btn-secondary btn-sm">Đã ứng tuyển</router-link>
            </template>

            <template v-else-if="auth.role === 'recruiter'">
              <router-link :to="{ name: 'recruiter-jobs' }" class="btn btn-secondary btn-sm">Tin tuyển dụng</router-link>
              <router-link :to="{ name: 'recruiter-company' }" class="btn btn-secondary btn-sm">Hồ sơ doanh nghiệp</router-link>
            </template>

            <template v-else-if="auth.role === 'admin'">
              <router-link :to="{ name: 'admin-stats' }" class="btn btn-secondary btn-sm">Thống kê</router-link>
              <router-link :to="{ name: 'admin-users' }" class="btn btn-secondary btn-sm">Người dùng</router-link>
            </template>
          </div>
        </div>
      </div>

      <!-- Main Layout 2 Columns -->
      <div class="profile-main-grid" style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; align-items: flex-start;">
        <!-- Left Column: Personal Information Form -->
        <div class="card">
          <h2 style="margin-bottom: 4px;">Thông tin tài khoản</h2>
          <p class="muted" style="margin-bottom: 20px;">
            <template v-if="auth.role === 'candidate'">
              Thông tin liên hệ được hiển thị cho nhà tuyển dụng khi bạn nộp đơn ứng tuyển
            </template>
            <template v-else-if="auth.role === 'recruiter'">
              Thông tin tài khoản nhà tuyển dụng hiển thị trên hệ thống
            </template>
            <template v-else>
              Thông tin tài khoản quản trị viên hệ thống
            </template>
          </p>

          <AlertMessage :message="error.message" />
          <AlertMessage type="success" :message="success" />

          <form @submit.prevent="submit" novalidate>
            <div class="form-group">
              <label for="email">Email đăng nhập</label>
              <input id="email" :value="email" type="email" disabled />
              <div class="hint">Email gắn liền với tài khoản hệ thống và không thể thay đổi</div>
            </div>

            <div class="form-group">
              <label for="name">Họ và tên hiển thị <span style="color: var(--danger)">*</span></label>
              <input
                id="name"
                v-model="form.name"
                type="text"
                placeholder="Nguyễn Văn An"
                :class="{ invalid: error.fields.name }"
              />
              <div v-if="error.fields.name" class="field-error">{{ error.fields.name }}</div>
            </div>

            <div v-if="auth.role === 'candidate'" class="form-row">
              <div class="form-group">
                <label for="phone">Số điện thoại liên hệ</label>
                <input
                  id="phone"
                  v-model="form.phone"
                  type="text"
                  placeholder="0912 345 678"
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
                  :class="{ invalid: error.fields.address }"
                />
                <div v-if="error.fields.address" class="field-error">{{ error.fields.address }}</div>
              </div>
            </div>

            <div
              v-if="auth.role === 'recruiter'"
              style="
                padding: 16px;
                border-radius: 8px;
                background: var(--bg-subtle);
                border: 1px solid var(--border-subtle);
                margin-bottom: 16px;
              "
            >
              <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 8px; flex-wrap: wrap;">
                <span style="font-size: 14px; font-weight: 500; color: var(--text-primary);">Doanh nghiệp liên kết</span>
                <router-link :to="{ name: 'recruiter-company' }" style="font-size: 13px; font-weight: 500;">
                  Chỉnh sửa doanh nghiệp
                </router-link>
              </div>
              <div v-if="company" style="font-size: 14px; color: var(--text-secondary); display: flex; flex-direction: column; gap: 4px;">
                <div>Tên công ty: <span style="color: var(--text-primary); font-weight: 500;">{{ company.name }}</span></div>
                <div v-if="company.address">Địa chỉ: {{ company.address }}</div>
                <div v-if="company.website">Website: {{ company.website }}</div>
              </div>
              <div v-else class="muted" style="font-size: 14px;">
                Bạn chưa cập nhật thông tin doanh nghiệp
              </div>
            </div>

            <div class="actions" style="justify-content: flex-end; padding-top: 16px; border-top: 1px solid var(--border-subtle);">
              <button class="btn" type="submit" :disabled="saving">
                <svg v-if="saving" width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
                  <circle cx="12" cy="12" r="10" stroke-width="2.5" stroke-opacity="0.3" />
                  <path d="M12 2a10 10 0 0 1 10 10" stroke-width="2.5" />
                </svg>
                <span>{{ saving ? 'Đang lưu...' : 'Lưu thay đổi' }}</span>
              </button>
            </div>
          </form>
        </div>

        <!-- Right Column: Avatar Settings & Account Status -->
        <div style="display: flex; flex-direction: column; gap: 16px;">
          <div class="card" style="margin-bottom: 0;">
            <h3 style="margin-bottom: 8px;">Ảnh đại diện</h3>
            <p class="muted" style="font-size: 13px; margin-bottom: 16px;">
              Định dạng JPG, PNG hoặc WebP tối đa 2 MB
            </p>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
              <button
                type="button"
                class="btn btn-sm"
                style="flex: 1;"
                :disabled="avatarUpdating"
                @click="openAvatarPicker"
              >
                {{ avatarUpdating ? 'Đang tải...' : avatarUrl ? 'Đổi ảnh đại diện' : 'Tải ảnh lên' }}
              </button>
              <button
                v-if="avatarUrl"
                type="button"
                class="btn btn-secondary btn-sm"
                :disabled="avatarUpdating"
                @click="removeAvatar"
              >
                Xóa ảnh
              </button>
            </div>
          </div>

          <div class="card" style="margin-bottom: 0;">
            <h3 style="margin-bottom: 12px;">Thông tin phiên</h3>
            <div style="display: flex; flex-direction: column; gap: 12px; font-size: 14px;">
              <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="muted">Trạng thái</span>
                <span class="badge badge-green">Hoạt động</span>
              </div>
              <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="muted">Vai trò</span>
                <span style="font-weight: 500; color: var(--text-primary);">{{ ROLE_LABEL[auth.role] }}</span>
              </div>
              <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="muted">Xác thực</span>
                <span class="mono" style="font-size: 13px; color: var(--text-primary);">JWT</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.profile-header-card {
  position: relative;
  padding: 0;
  overflow: hidden;
  margin-bottom: 24px;
}

.profile-cover {
  height: 72px;
  background: var(--bg-subtle);
  border-bottom: 1px solid var(--border-subtle);
}

.profile-summary-bar {
  padding: 20px 24px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
}

.profile-avatar-wrapper {
  width: 84px;
  height: 84px;
  margin-top: -52px;
  position: relative;
  z-index: 3;
  flex-shrink: 0;
}

.profile-avatar-circle {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  background: var(--bg-subtle);
  color: var(--text-primary);
  font-size: 28px;
  font-weight: 500;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 3px solid var(--bg-surface);
  box-shadow: var(--shadow-sm);
  overflow: hidden;
}

.profile-main-grid > * {
  min-width: 0;
}

.avatar-camera-btn {
  position: absolute;
  right: 0;
  bottom: 0;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 1px solid var(--border-default);
  background: var(--bg-surface);
  color: var(--text-primary);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  box-shadow: var(--shadow-xs);
  transition: border-color 150ms cubic-bezier(0.22, 1, 0.36, 1), color 150ms cubic-bezier(0.22, 1, 0.36, 1);
  padding: 0;
}

.avatar-camera-btn:hover:not(:disabled) {
  border-color: var(--accent);
  color: var(--accent);
}

.avatar-camera-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

@media (max-width: 860px) {
  .profile-main-grid {
    grid-template-columns: 1fr !important;
  }
}
</style>
