<script setup>
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()

function logout() {
  auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="narrow card" style="margin: 3.5rem auto; text-align: center; padding: 3rem 2rem; border-radius: 16px;">
    <div style="width: 64px; height: 64px; margin: 0 auto 1.25rem; border-radius: 50%; background: #fef2f2; color: #ef4444; display: flex; align-items: center; justify-content: center;">
      <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
      </svg>
    </div>
    <h1 style="justify-content: center; font-size: 1.5rem; margin-bottom: 0.5rem;">Không có quyền truy cập</h1>
    <p class="muted" style="margin-bottom: 2rem;">Tài khoản của bạn không được phép mở trang này hoặc không đủ quyền hạn.</p>

    <div class="actions" style="justify-content: center;">
      <router-link class="btn" to="/">Về trang chủ</router-link>
      <router-link class="btn btn-secondary" to="/jobs">Tìm việc</router-link>
      <button class="btn btn-secondary" type="button" @click="logout">Đăng xuất</button>
    </div>
  </div>
</template>
