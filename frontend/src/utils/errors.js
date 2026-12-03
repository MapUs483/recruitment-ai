// Chuyển lỗi Axios thành { message, fields, status } để hiển thị thân thiện.
export function parseApiError(error) {
  const res = error?.response

  if (!res) {
    return {
      message: 'Không kết nối được máy chủ. Vui lòng kiểm tra backend và thử lại.',
      fields: {},
      status: 0,
    }
  }

  const fields = {}
  let message = res.data?.message || 'Đã có lỗi xảy ra. Vui lòng thử lại.'

  if (res.status === 422) {
    const errors = res.data?.errors

    // Lỗi validate theo từng trường → hiển thị dưới ô nhập.
    // 422 không có `errors` (server chủ động từ chối, ví dụ CV chưa có kỹ năng) → giữ nguyên thông báo của server.
    if (errors && typeof errors === 'object') {
      for (const [key, list] of Object.entries(errors)) {
        fields[key] = Array.isArray(list) ? list[0] : String(list)
      }
      message = 'Vui lòng kiểm tra lại thông tin đã nhập.'
    }
  } else if (res.status === 403) {
    message = res.data?.message || 'Bạn không có quyền thực hiện thao tác này.'
  } else if (res.status === 404) {
    message = 'Không tìm thấy dữ liệu yêu cầu.'
  } else if (res.status >= 500) {
    message = 'Máy chủ gặp lỗi. Vui lòng thử lại sau.'
  }

  return { message, fields, status: res.status }
}
