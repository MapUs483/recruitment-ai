import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

// Trang chủ theo vai trò.
function homeFor(role) {
  if (role === 'candidate') return { name: 'dashboard' }
  if (role === 'recruiter') return { name: 'recruiter-jobs' }
  if (role === 'admin') return { name: 'admin-stats' }
  return { name: 'forbidden' }
}

const candidateOnly = { requiresAuth: true, roles: ['candidate'] }
const recruiterOnly = { requiresAuth: true, roles: ['recruiter'] }
const adminOnly = { requiresAuth: true, roles: ['admin'] }

const routes = [
  {
    path: '/',
    name: 'home',
    redirect: () => {
      const auth = useAuthStore()
      return auth.isLoggedIn ? homeFor(auth.role) : { name: 'jobs' }
    },
  },

  { path: '/login', name: 'login', component: () => import('../pages/LoginPage.vue'), meta: { guestOnly: true } },
  { path: '/register', name: 'register', component: () => import('../pages/RegisterPage.vue'), meta: { guestOnly: true } },

  // Công khai: tìm việc và xem chi tiết không cần đăng nhập (UC07, UC08)
  { path: '/jobs', name: 'jobs', component: () => import('../pages/JobSearchPage.vue') },
  { path: '/jobs/:id(\\d+)', name: 'job-detail', component: () => import('../pages/JobDetailPage.vue') },

  // Hồ sơ tài khoản (tất cả vai trò đã đăng nhập)
  { path: '/profile', name: 'profile', component: () => import('../pages/ProfilePage.vue'), meta: { requiresAuth: true } },

  // Ứng viên
  { path: '/dashboard', name: 'dashboard', component: () => import('../pages/DashboardPage.vue'), meta: candidateOnly },
  { path: '/cvs', name: 'cvs', component: () => import('../pages/CvListPage.vue'), meta: candidateOnly },
  { path: '/cvs/create', name: 'cv-create', component: () => import('../pages/CvCreatePage.vue'), meta: candidateOnly },
  { path: '/cvs/upload', name: 'cv-upload', component: () => import('../pages/CvUploadPage.vue'), meta: candidateOnly },
  { path: '/cvs/:id(\\d+)', name: 'cv-detail', component: () => import('../pages/CvDetailPage.vue'), meta: candidateOnly },
  { path: '/cvs/:id(\\d+)/edit', name: 'cv-edit', component: () => import('../pages/CvCreatePage.vue'), meta: candidateOnly },
  { path: '/recommended-jobs', name: 'recommended-jobs', component: () => import('../pages/RecommendedJobsPage.vue'), meta: candidateOnly },
  { path: '/my-applications', name: 'my-applications', component: () => import('../pages/MyApplicationsPage.vue'), meta: candidateOnly },

  // Nhà tuyển dụng
  { path: '/recruiter/company', name: 'recruiter-company', component: () => import('../pages/CompanyPage.vue'), meta: recruiterOnly },
  { path: '/recruiter/jobs', name: 'recruiter-jobs', component: () => import('../pages/RecruiterJobsPage.vue'), meta: recruiterOnly },
  { path: '/recruiter/jobs/create', name: 'recruiter-job-create', component: () => import('../pages/JobFormPage.vue'), meta: recruiterOnly },
  { path: '/recruiter/jobs/:id(\\d+)/edit', name: 'recruiter-job-edit', component: () => import('../pages/JobFormPage.vue'), meta: recruiterOnly },
  {
    path: '/recruiter/jobs/:id(\\d+)/applications',
    name: 'job-applications',
    component: () => import('../pages/JobApplicationsPage.vue'),
    meta: recruiterOnly,
  },
  {
    path: '/recruiter/applications/:id(\\d+)/cv',
    name: 'application-cv',
    component: () => import('../pages/ApplicationCvPage.vue'),
    meta: recruiterOnly,
  },
  { path: '/recruiter/matching', name: 'recruiter-matching', component: () => import('../pages/MatchingPage.vue'), meta: recruiterOnly },

  // Admin
  { path: '/admin/stats', name: 'admin-stats', component: () => import('../pages/AdminStatsPage.vue'), meta: adminOnly },
  { path: '/admin/users', name: 'admin-users', component: () => import('../pages/AdminUsersPage.vue'), meta: adminOnly },
  { path: '/admin/jobs', name: 'admin-jobs', component: () => import('../pages/AdminJobsPage.vue'), meta: adminOnly },
  { path: '/admin/recruiters', name: 'admin-recruiters', component: () => import('../pages/AdminRecruitersPage.vue'), meta: adminOnly },

  { path: '/forbidden', name: 'forbidden', component: () => import('../pages/ForbiddenPage.vue'), meta: { requiresAuth: true } },
  { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('../pages/NotFoundPage.vue') },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

// Route guard: đăng nhập + vai trò.
router.beforeEach((to) => {
  const auth = useAuthStore()

  if (to.meta.guestOnly && auth.isLoggedIn) {
    return { name: 'home' }
  }

  if (to.meta.requiresAuth && !auth.isLoggedIn) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.roles && !to.meta.roles.includes(auth.role)) {
    return { name: 'forbidden' }
  }

  return true
})

export default router
