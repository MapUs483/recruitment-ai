<script setup>
defineProps({
  text: { type: String, default: 'Đang tải dữ liệu...' },
})
</script>

<template>
  <div class="empty" style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.85rem; padding: 3rem 1rem;">
    <svg width="36" height="36" viewBox="0 0 24 24" stroke="var(--primary)" fill="none" style="animation: spin 0.8s linear infinite;">
      <circle cx="12" cy="12" r="10" stroke-width="3" stroke="currentColor" stroke-opacity="0.2" stroke-linecap="round"></circle>
      <path d="M12 2a10 10 0 0 1 10 10" stroke-width="3" stroke="currentColor" stroke-linecap="round"></path>
    </svg>
    <span style="font-weight: 500; color: var(--muted); font-size: 0.95rem;">{{ text }}</span>
  </div>
</template>

<style scoped>
@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
