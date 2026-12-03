import http from './http'

export const pingApi = () => http.get('/ping').then((r) => r.data)

export const registerApi = (payload) => http.post('/register', payload).then((r) => r.data)
export const loginApi = (payload) => http.post('/login', payload).then((r) => r.data)
export const getSocialRedirectApi = (provider) => http.get(`/auth/${provider}/redirect`).then((r) => r.data)
export const socialLoginApi = (provider, payload) =>
  http.post(`/auth/${provider}/social-login`, payload).then((r) => r.data)
export const configureSocialProviderApi = (provider, payload) =>
  http.post(`/auth/${provider}/configure`, payload).then((r) => r.data)

export const getProfileApi = () => http.get('/profile').then((r) => r.data)
export const updateProfileApi = (payload) => http.put('/profile', payload).then((r) => r.data)
export const uploadAvatarApi = (formData) => http.post('/profile/avatar', formData).then((r) => r.data)
export const deleteAvatarApi = () => http.delete('/profile/avatar').then((r) => r.data)

export const getSkillsApi = () => http.get('/skills').then((r) => r.data)

export const getCvsApi = () => http.get('/cvs').then((r) => r.data)
export const getCvApi = (id) => http.get(`/cvs/${id}`).then((r) => r.data)
export const createCvApi = (payload) => http.post('/cvs', payload).then((r) => r.data)
export const updateCvApi = (id, payload) => http.put(`/cvs/${id}`, payload).then((r) => r.data)
export const uploadCvApi = (formData) => http.post('/cvs/upload', formData).then((r) => r.data)
export const deleteCvApi = (id) => http.delete(`/cvs/${id}`).then((r) => r.data)
export const getCvFileBlobApi = (id) => http.get(`/cvs/${id}/file`, { responseType: 'blob' }).then((r) => r.data)
export const getCvImageBlobApi = (id) => http.get(`/cvs/${id}/image`, { responseType: 'blob' }).then((r) => r.data)
export const uploadCvImageApi = (id, formData) => http.post(`/cvs/${id}/image`, formData).then((r) => r.data)
export const deleteCvImageApi = (id) => http.delete(`/cvs/${id}/image`).then((r) => r.data)

// Phân tích bằng AI có thể mất vài chục giây nên nâng timeout riêng (mặc định chung là 30 giây).
export const parseCvApi = (id) => http.post(`/cvs/${id}/parse`, null, { timeout: 120000 }).then((r) => r.data)

// ===== Sprint 2 =====
export const getJobsApi = (params) => http.get('/jobs', { params }).then((r) => r.data)
export const getJobApi = (id) => http.get(`/jobs/${id}`).then((r) => r.data)

export const getCompanyApi = () => http.get('/company').then((r) => r.data)
export const updateCompanyApi = (payload) => http.put('/company', payload).then((r) => r.data)

export const getMyJobsApi = () => http.get('/company/jobs').then((r) => r.data)
export const createJobApi = (payload) => http.post('/jobs', payload).then((r) => r.data)
export const updateJobApi = (id, payload) => http.put(`/jobs/${id}`, payload).then((r) => r.data)
export const deleteJobApi = (id) => http.delete(`/jobs/${id}`).then((r) => r.data)

export const getBasicMatchingApi = (params) => http.get('/matching/basic', { params }).then((r) => r.data)

// ===== Sprint 3 =====
export const applyApi = (payload) => http.post('/applications', payload).then((r) => r.data)
export const getMyApplicationsApi = () => http.get('/applications/me').then((r) => r.data)

// Gợi ý việc làm & kiểm tra độ phù hợp bằng AI cho Ứng viên
export const getCandidateRecommendationsApi = (params) =>
  http.get('/candidate/recommendations', { params }).then((r) => r.data)
export const runCandidateAiMatchingApi = (payload) =>
  http.post('/candidate/matching/ai', payload, { timeout: 120000 }).then((r) => r.data)

// params: { min_score, sort, status, search, skill_id, parse_status, page, per_page }
export const getJobApplicationsApi = (jobId, params) =>
  http.get(`/jobs/${jobId}/applications`, { params }).then((r) => r.data)
export const exportJobApplicationsCsvApi = (jobId, params) =>
  http.get(`/jobs/${jobId}/applications/export`, { params, responseType: 'blob' })
export const bulkUpdateApplicationStatusApi = (jobId, payload) =>
  http.patch(`/jobs/${jobId}/applications/bulk-status`, payload).then((r) => r.data)
export const updateApplicationStatusApi = (id, status) =>
  http.patch(`/applications/${id}/status`, { status }).then((r) => r.data)
export const updateApplicationNoteApi = (id, note) =>
  http.patch(`/applications/${id}/note`, { note }).then((r) => r.data)
export const getApplicationCvApi = (id) => http.get(`/applications/${id}/cv`).then((r) => r.data)

// Trả nguyên response (không .data) để đọc header Content-Disposition lấy tên file.
export const downloadApplicationCvApi = (id) => http.get(`/applications/${id}/cv/file`, { responseType: 'blob' })
export const getApplicationCvBlobApi = (id) =>
  http.get(`/applications/${id}/cv/file`, { params: { inline: 1 }, responseType: 'blob' }).then((r) => r.data)
export const getApplicationCvImageBlobApi = (id) =>
  http.get(`/applications/${id}/cv/image`, { responseType: 'blob' }).then((r) => r.data)

// ===== Sprint 4 =====
// Chấm điểm bằng AI có thể mất vài chục giây nên nâng timeout riêng.
export const runAiMatchingApi = (payload) => http.post('/matching/ai', payload, { timeout: 120000 }).then((r) => r.data)
export const runJobScreeningApi = (jobId, payload = null) =>
  http.post(`/jobs/${jobId}/screening`, payload, { timeout: 600000 }).then((r) => r.data)
export const getJobScreeningApi = (jobId, params) =>
  http.get(`/jobs/${jobId}/screening`, { params }).then((r) => r.data)
export const reviewScreeningApplicationApi = (jobId, applicationId, decision) =>
  http.patch(`/jobs/${jobId}/screening/${applicationId}/review`, { decision }).then((r) => r.data)
export const bulkReviewScreeningApi = (jobId, payload) =>
  http.patch(`/jobs/${jobId}/screening/bulk-review`, payload).then((r) => r.data)
export const moveScreeningApplicationToInterviewApi = (jobId, applicationId) =>
  http.post(`/jobs/${jobId}/screening/${applicationId}/interview`).then((r) => r.data)
export const bulkInterviewScreeningApi = (jobId, payload) =>
  http.post(`/jobs/${jobId}/screening/bulk-interview`, payload).then((r) => r.data)

export const getAdminUsersApi = (params) => http.get('/admin/users', { params }).then((r) => r.data)
export const updateAdminUserApi = (id, status) => http.patch(`/admin/users/${id}`, { status }).then((r) => r.data)

export const getAdminJobsApi = (params) => http.get('/admin/jobs', { params }).then((r) => r.data)
export const setAdminJobHiddenApi = (id, hidden) => http.patch(`/admin/jobs/${id}`, { hidden }).then((r) => r.data)
export const deleteAdminJobApi = (id) => http.delete(`/admin/jobs/${id}`).then((r) => r.data)

export const getAdminRecruitersApi = (params) => http.get('/admin/recruiters', { params }).then((r) => r.data)
export const updateAdminRecruiterApi = (id, status) =>
  http.patch(`/admin/recruiters/${id}`, { status }).then((r) => r.data)

export const getAdminStatsApi = () => http.get('/admin/stats').then((r) => r.data)
