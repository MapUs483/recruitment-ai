// Nhãn và lớp hiển thị dùng chung: trạng thái đơn, phân tích CV, điểm Matching, người dùng, ngày giờ.

export const APPLICATION_STATUS_LABELS = {
  submitted: 'Đã nộp',
  reviewing: 'Đang xem xét',
  interview: 'Phỏng vấn',
  rejected: 'Từ chối',
  accepted: 'Trúng tuyển',
}

// Trạng thái nhà tuyển dụng được đặt ("Đã nộp" chỉ là trạng thái ban đầu).
export const APPLICATION_STATUS_OPTIONS = [
  { value: 'reviewing', label: 'Đang xem xét' },
  { value: 'interview', label: 'Phỏng vấn' },
  { value: 'rejected', label: 'Từ chối' },
  { value: 'accepted', label: 'Trúng tuyển' },
]

const STATUS_CLASS = {
  submitted: 'badge',
  reviewing: 'badge badge-yellow',
  interview: 'badge badge-purple',
  rejected: 'badge badge-red',
  accepted: 'badge badge-green',
}

export const statusBadgeClass = (status) => STATUS_CLASS[status] ?? 'badge'

const PARSE_STATUS = {
  pending: { label: 'Chưa phân tích', cls: 'badge' },
  success: { label: 'Đã phân tích', cls: 'badge badge-green' },
  failed: { label: 'Phân tích thất bại', cls: 'badge badge-red' },
}

export const parseStatusInfo = (status) => PARSE_STATUS[status] ?? PARSE_STATUS.pending

// ===== Matching (Sprint 4) =====
const MATCH_METHOD = { ai: 'AI', basic: 'Cơ bản' }
export const matchMethodLabel = (method) => MATCH_METHOD[method] ?? method

// Màu theo ngưỡng: từ 70 trở lên tốt, từ 40 trở lên trung bình, dưới 40 thấp.
export function scoreBadgeClass(score) {
  if (score >= 70) return 'badge badge-green'
  if (score >= 40) return 'badge badge-yellow'
  return 'badge badge-red'
}

// ===== Admin (Sprint 4) =====
export const ROLE_LABEL = {
  candidate: 'Ứng viên',
  recruiter: 'Nhà tuyển dụng',
  admin: 'Quản trị viên',
}

const USER_STATUS = {
  active: { label: 'Hoạt động', cls: 'badge badge-green' },
  locked: { label: 'Bị khóa', cls: 'badge badge-red' },
}

export const userStatusInfo = (status) => USER_STATUS[status] ?? USER_STATUS.active

export const formatDate = (value) => (value ? new Date(value).toLocaleDateString('vi-VN') : '')
export const formatDateTime = (value) => (value ? new Date(value).toLocaleString('vi-VN') : '')
