import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const target = env.VITE_API_PROXY_TARGET || 'http://127.0.0.1:8000'

  return {
    plugins: [vue()],
    server: {
      port: 5173,
      proxy: {
        // Frontend gọi /api/... và Vite chuyển tiếp sang Laravel, không cần CORS khi dev.
        '/api': { target, changeOrigin: true },
      },
    },
  }
})
