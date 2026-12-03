import { defineStore } from 'pinia'
import { loginApi, registerApi, socialLoginApi } from '../api/endpoints'
import { TOKEN_KEY, USER_KEY } from '../api/http'

function readStorage(key) {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

function readUser() {
  const raw = readStorage(USER_KEY)
  if (!raw) return null
  try {
    return JSON.parse(raw)
  } catch {
    return null
  }
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: readStorage(TOKEN_KEY),
    user: readUser(),
  }),

  getters: {
    isLoggedIn: (state) => !!state.token && !!state.user,
    role: (state) => state.user?.role ?? null,
  },

  actions: {
    setSession(token, user) {
      this.token = token
      this.user = user
      try {
        localStorage.setItem(TOKEN_KEY, token)
        localStorage.setItem(USER_KEY, JSON.stringify(user))
      } catch {
        // Không lưu được: phiên chỉ tồn tại đến khi tải lại trang.
      }
    },

    updateUser(partial) {
      if (!this.user) return
      const next = { ...this.user, ...partial }
      this.user = next
      try {
        localStorage.setItem(USER_KEY, JSON.stringify(next))
      } catch {
        // bỏ qua
      }
    },

    clearSession() {
      this.token = null
      this.user = null
      try {
        localStorage.removeItem(TOKEN_KEY)
        localStorage.removeItem(USER_KEY)
      } catch {
        // bỏ qua
      }
    },

    async login(credentials) {
      const data = await loginApi(credentials)
      this.setSession(data.token, data.user)
    },

    async register(payload) {
      const data = await registerApi(payload)
      this.setSession(data.token, data.user)
    },

    async socialLogin(provider, payload) {
      const data = await socialLoginApi(provider, payload)
      this.setSession(data.token, data.user)
      return data
    },

    logout() {
      this.clearSession()
    },
  },
})
