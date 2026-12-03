<script setup>
defineProps({
  page: { type: Number, default: 1 },
  lastPage: { type: Number, default: 1 },
})

defineEmits(['change'])
</script>

<template>
  <div v-if="lastPage > 1" class="pagination">
    <button
      class="btn btn-secondary btn-sm"
      type="button"
      :disabled="page <= 1"
      title="Trang trước"
      @click="$emit('change', page - 1)"
    >
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="15 18 9 12 15 6" />
      </svg>
      <span>Trước</span>
    </button>

    <div class="pagination-text" style="padding: 0 8px;">
      Trang <span style="color: var(--text-primary); font-weight: 500;">{{ page }}</span> / {{ lastPage }}
    </div>

    <button
      class="btn btn-secondary btn-sm"
      type="button"
      :disabled="page >= lastPage"
      title="Trang sau"
      @click="$emit('change', page + 1)"
    >
      <span>Sau</span>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="9 18 15 12 9 6" />
      </svg>
    </button>
  </div>
</template>
