<script setup>
import { onMounted, reactive, ref } from 'vue'
import { getCompanyApi, updateCompanyApi } from '../api/endpoints'
import { parseApiError } from '../utils/errors'
import AlertMessage from '../components/AlertMessage.vue'
import LoadingState from '../components/LoadingState.vue'

const loading = ref(true)
const saving = ref(false)
const hasCompany = ref(false)
const form = reactive({ name: '', address: '', website: '', description: '' })
const error = ref({ message: '', fields: {} })
const success = ref('')

function fill(company) {
  form.name = company?.name || ''
  form.address = company?.address || ''
  form.website = company?.website || ''
  form.description = company?.description || ''
}

onMounted(async () => {
  try {
    const data = await getCompanyApi()
    hasCompany.value = !!data.company
    fill(data.company)
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    loading.value = false
  }
})

async function submit() {
  saving.value = true
  success.value = ''
  error.value = { message: '', fields: {} }

  const textOrNull = (v) => (v && v.trim() ? v.trim() : null)

  try {
    const data = await updateCompanyApi({
      name: form.name.trim(),
      address: textOrNull(form.address),
      website: textOrNull(form.website),
      description: textOrNull(form.description),
    })
    hasCompany.value = true
    fill(data.company)
    success.value = data.message || 'Cập nhật thông tin công ty thành công.'
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="narrow" style="margin: 0 auto; max-width: 680px;">
    <div style="margin-bottom: 1.5rem;">
      <h1>Thông tin doanh nghiệp</h1>
      <p class="muted">Hồ sơ công ty sẽ hiển thị công khai trên các tin tuyển dụng của bạn</p>
    </div>

    <LoadingState v-if="loading" />

    <div v-else class="card" style="border-radius: 16px; padding: 2rem; box-shadow: var(--shadow-sm);">
      <AlertMessage v-if="!hasCompany" type="info" message="Bạn chưa có thông tin công ty. Vui lòng nhập đầy đủ để có thể đăng tin tuyển dụng." />
      <AlertMessage :message="error.message" />
      <AlertMessage type="success" :message="success" />

      <form @submit.prevent="submit" novalidate>
        <div class="form-group">
          <label for="name">Tên công ty / Doanh nghiệp <span style="color: var(--danger)">*</span></label>
          <input
            id="name"
            v-model="form.name"
            type="text"
            placeholder="Ví dụ: Công ty Cổ phần Công nghệ ABC"
            :class="{ invalid: error.fields.name }"
          />
          <div v-if="error.fields.name" class="field-error">{{ error.fields.name }}</div>
        </div>

        <div class="form-group">
          <label for="address">Địa chỉ trụ sở chính</label>
          <input
            id="address"
            v-model="form.address"
            type="text"
            placeholder="Số nhà, đường, quận/huyện, tỉnh/thành phố"
            :class="{ invalid: error.fields.address }"
          />
          <div v-if="error.fields.address" class="field-error">{{ error.fields.address }}</div>
        </div>

        <div class="form-group">
          <label for="website">Website chính thức</label>
          <input
            id="website"
            v-model="form.website"
            type="text"
            placeholder="https://company.vn"
            :class="{ invalid: error.fields.website }"
          />
          <div v-if="error.fields.website" class="field-error">{{ error.fields.website }}</div>
        </div>

        <div class="form-group">
          <label for="description">Giới thiệu tổng quan về doanh nghiệp</label>
          <textarea
            id="description"
            v-model="form.description"
            style="min-height: 140px;"
            placeholder="Tầm nhìn, sứ mệnh, môi trường làm việc, chế độ đãi ngộ..."
            :class="{ invalid: error.fields.description }"
          ></textarea>
          <div v-if="error.fields.description" class="field-error">{{ error.fields.description }}</div>
        </div>

        <div class="actions" style="margin-top: 1.5rem; justify-content: flex-end;">
          <button class="btn" type="submit" :disabled="saving" style="padding: 0.75rem 2rem;">
            <svg v-if="saving" width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" fill="none" style="animation: spin 0.8s linear infinite;">
              <circle cx="12" cy="12" r="10" stroke-width="3" stroke-opacity="0.3"></circle>
              <path d="M12 2a10 10 0 0 1 10 10" stroke-width="3"></path>
            </svg>
            <span>{{ saving ? 'Đang lưu...' : 'Lưu thông tin công ty' }}</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>
