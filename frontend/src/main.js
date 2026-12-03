import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { autoAnimatePlugin } from '@formkit/auto-animate/vue'
import App from './App.vue'
import router from './router'
import './style.css'

const app = createApp(App)

// Pinia phải được cài trước router vì route guard dùng store.
app.use(createPinia())
app.use(router)
app.use(autoAnimatePlugin, {
  duration: 240,
  easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
})
app.mount('#app')
