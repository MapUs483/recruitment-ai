<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppNavbar from './components/AppNavbar.vue'

const route = useRoute()

// Dựng lại trang khi đổi route hoặc tham số (vd. đăng tin → sửa tin dùng chung một component),
// nhưng không dựng lại khi chỉ đổi query (bộ lọc, số trang).
const routeKey = computed(() => `${String(route.name)}:${JSON.stringify(route.params)}`)
</script>

<template>
  <AppNavbar />
  <main class="container">
    <router-view v-slot="{ Component }">
      <Transition name="page-fade" mode="out-in">
        <component :is="Component" :key="routeKey" />
      </Transition>
    </router-view>
  </main>
</template>
