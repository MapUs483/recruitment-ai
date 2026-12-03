<script setup>
import { onMounted, ref } from 'vue'
import { pingApi } from '../api/endpoints'

// Kiểm tra kết nối Frontend - Backend - Database bằng API mẫu.
const state = ref('loading') // loading | ok | bad
const text = ref('Đang kiểm tra kết nối...')

onMounted(async () => {
  try {
    const data = await pingApi()
    if (data.database === 'connected') {
      state.value = 'ok'
      text.value = 'Hệ thống hoạt động bình thường'
    } else {
      state.value = 'bad'
      text.value = 'Chưa kết nối được CSDL'
    }
  } catch {
    state.value = 'bad'
    text.value = 'Mất kết nối backend'
  }
})
</script>

<template>
  <span style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.2rem 0.6rem; background: #f8fafc; border-radius: 9999px; border: 1px solid var(--border); font-size: 0.8rem; font-weight: 500;">
    <span class="status-dot" :class="{ ok: state === 'ok', bad: state === 'bad' }"></span>
    <span :style="{ color: state === 'ok' ? '#059669' : state === 'bad' ? '#dc2626' : 'var(--muted)' }">{{ text }}</span>
  </span>
</template>
