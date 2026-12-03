<template>
  <div class="narrow card" style="margin: 48px auto; text-align: center; padding: 32px 24px;">
    <div class="mono" style="font-size: 48px; font-weight: 500; line-height: 1; color: var(--text-primary); margin-bottom: 12px;">
      404
    </div>
    <h1 style="justify-content: center; font-size: 20px; margin-bottom: 8px;">Không tìm thấy trang</h1>
    <p class="muted" style="margin-bottom: 24px;">Đường dẫn bạn yêu cầu không tồn tại hoặc đã được chuyển sang địa chỉ khác</p>
    <div style="display: flex; justify-content: center;">
      <router-link class="btn btn-sm" to="/">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
          <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
          <polyline points="9 22 9 12 15 12 15 22" />
        </svg>
        <span>Về trang chủ</span>
      </router-link>
    </div>
  </div>
</template>
