import axios from 'axios'

export const TOKEN_KEY = 'rai_token'
export const USER_KEY = 'rai_user'

const rawApiBaseUrl = (import.meta.env.VITE_API_BASE_URL || '').trim().replace(/\/+$/, '')

/**
 * Chuyển đổi đường dẫn tài nguyên tương đối `/api/...` (vd. avatar) sang URL tuyệt đối
 * khi frontend deploy tách domain khỏi backend qua `VITE_API_BASE_URL`.
 */
export function resolveApiAssetUrl(url) {
  if (!url) return null
  if (/^https?:\/\//i.test(url) || url.startsWith('blob:') || url.startsWith('data:')) {
    return url
  }
  if (!rawApiBaseUrl || rawApiBaseUrl === '/api' || !/^https?:\/\//i.test(rawApiBaseUrl)) {
    return url
  }
  const origin = new URL(rawApiBaseUrl).origin
  return url.startsWith('/') ? `${origin}${url}` : `${origin}/${url}`
}

const http = axios.create({
  baseURL: rawApiBaseUrl || '/api',
  headers: { Accept: 'application/json' },
  timeout: 30000,
})

// Gắn JWT vào mọi request nếu có.
http.interceptors.request.use((config) => {
  try {
    const token = localStorage.getItem(TOKEN_KEY)
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }
  } catch {
    // localStorage không khả dụng: bỏ qua, request đi không kèm token.
  }
  return config
})

// Token hết hạn/không hợp lệ (401) hoặc tài khoản vừa bị Admin khóa (403 account_locked)
// → xóa phiên và quay về trang đăng nhập.
http.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error.response?.status
    const url = error.config?.url || ''
    const isAuthRequest = url.endsWith('/login') || url.endsWith('/register')
    const locked = status === 403 && error.response?.data?.code === 'account_locked'

    if ((status === 401 || locked) && !isAuthRequest) {
      try {
        localStorage.removeItem(TOKEN_KEY)
        localStorage.removeItem(USER_KEY)
      } catch {
        // bỏ qua
      }
      if (window.location.pathname !== '/login') {
        window.location.href = locked ? '/login?locked=1' : '/login?expired=1'
      }
    }
    return Promise.reject(error)
  },
)

export default http
