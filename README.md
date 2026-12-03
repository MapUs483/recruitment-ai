# Hệ thống hỗ trợ tuyển dụng với AI (CS403)

Đồ án CS403 – phát triển theo Scrum (4 Sprint). Gồm 3 phần tách riêng:

```
recruitment-ai/
├── backend/      Laravel (REST API, JWT, MySQL)         – chỉ chứa mã nguồn của dự án (xem bước 1)
├── frontend/     Vue 3 + Vite + Pinia + Vue Router + Axios
└── ai-service/   Python FastAPI – gọi Claude API để phân tích CV và chấm điểm Matching
```

Luồng: **Vue → Laravel API → MySQL**, và **Laravel → AI Service (REST) → Claude API**.

## Chức năng

| Vai trò | Chức năng chính |
|---|---|
| Ứng viên | Đăng ký/đăng nhập, hồ sơ, tạo CV trực tuyến, upload CV (PDF/DOCX), AI trích xuất kỹ năng–kinh nghiệm–học vấn rồi chỉnh sửa, tìm việc, ứng tuyển, theo dõi trạng thái |
| Nhà tuyển dụng | Thông tin công ty, đăng/sửa/xóa tin kèm kỹ năng yêu cầu, quản lý ứng viên (đổi trạng thái, xem/tải CV), Matching cơ bản và Matching bằng AI (điểm 0–100, điểm từng tiêu chí, bằng chứng), phễu sàng lọc theo kỹ năng bắt buộc, điểm tối thiểu, xếp hạng và duyệt chuyển phỏng vấn |
| Admin | Khóa/mở khóa người dùng và nhà tuyển dụng, ẩn/xóa tin vi phạm, thống kê hệ thống |

## Yêu cầu

PHP 8.2+ (extension `zip`, `mbstring`), Composer, MySQL 8, Node.js 18+, Python 3.10+, khóa Claude API (chỉ cần cho phần AI).

## Cài đặt

### 1. Backend (Laravel)

Thư mục `backend/` chỉ chứa **mã nguồn của dự án** (không có thư viện lõi Laravel). Dựng khung Laravel rồi trộn vào, file của dự án luôn được ưu tiên:

```bash
cd recruitment-ai
composer create-project laravel/laravel laravel-tmp
cp -rn laravel-tmp/. backend/     # -n: KHÔNG ghi đè file đã có trong backend/
rm -rf laravel-tmp
cd backend
composer require tymon/jwt-auth smalot/pdfparser
php artisan vendor:publish --provider="Tymon\JWTAuth\Providers\LaravelServiceProvider"
php artisan jwt:secret
```

> Nếu `cp -n` báo lỗi do bản coreutils mới, dùng thay thế: `rsync -a --ignore-existing laravel-tmp/ backend/`.

Sau đó chỉnh 3 chỗ (nội dung có sẵn trong `backend/_setup/`, xóa thư mục này khi xong):

1. `config/auth.php`: thêm guard `api` (driver `jwt`) – xem `_setup/auth.guards.snippet.php`.
2. `config/services.php`: thêm mục `ai` – xem `_setup/services.ai.snippet.php`.
3. `.env`: điền DB và các biến AI – xem `_setup/env.additions.txt` (**bắt buộc** `QUEUE_CONNECTION=sync`).

Tạo database `recruitment_ai` trong MySQL, rồi:

```bash
php artisan migrate --seed
PHP_CLI_SERVER_WORKERS=4 php artisan serve      # http://127.0.0.1:8000
```

> Windows PowerShell: `$env:PHP_CLI_SERVER_WORKERS=4; php artisan serve`.
> Biến này giúp backend vẫn phục vụ request khác trong lúc chờ AI phản hồi.

Migration `create_jobs_table` xóa bảng `jobs` (hàng đợi) mặc định của Laravel để tạo bảng tin tuyển dụng đúng đồ án; dự án không dùng queue.

### 2. AI Service (Python)

```bash
cd ai-service
python -m venv .venv && source .venv/bin/activate     # Windows: .venv\Scripts\activate
pip install -r requirements.txt
cp .env.example .env          # điền AI_API_KEY
uvicorn main:app --port 8001 --reload
```

Không có `AI_API_KEY`, service vẫn chạy; chức năng phân tích CV báo lỗi thân thiện và Matching AI tự chuyển sang Matching cơ bản.

### 3. Frontend (Vue)

```bash
cd frontend
npm install
cp .env.example .env
npm run dev                   # http://localhost:5173
```

Vite proxy `/api` sang Laravel nên không cần cấu hình CORS khi phát triển.

## Tài khoản demo (mật khẩu `Password123`)

| Email | Vai trò |
|---|---|
| `admin@example.com` | Admin |
| `recruiter@example.com` | Nhà tuyển dụng (Công ty Demo A, có sẵn 2 tin) |
| `recruiter2@example.com` | Nhà tuyển dụng (Công ty Demo B, có sẵn 1 tin) |

Ứng viên: tự đăng ký tại `/register`. **Đổi mật khẩu các tài khoản này khi triển khai thật.**

## Cấu hình đáng chú ý

- **Trọng số Matching AI**: bảng `matching_configs` (mặc định kỹ năng 0.5, kinh nghiệm 0.3, học vấn 0.2; hệ thống tự chuẩn hóa để tổng bằng 1). Chỉnh trực tiếp trong CSDL, ví dụ:
  `UPDATE matching_configs SET skill_weight=0.6, experience_weight=0.25, education_weight=0.15;`
- **Model AI**: `AI_MODEL` (phân tích CV) và `AI_MATCH_MODEL` (chấm điểm, tùy chọn) trong `ai-service/.env`.
- **Bảo vệ AI Service**: đặt cùng giá trị `AI_SERVICE_TOKEN` ở cả `backend/.env` và `ai-service/.env`.
- **Nhật ký thao tác Admin**: ghi vào `storage/logs/laravel.log` (dòng `ADMIN_ACTION`).
- File CV lưu tại `storage/app/private/cvs` (không truy cập công khai).

## Phân quyền (tóm tắt)

- Thiếu/hết hạn token → 401; sai vai trò hoặc sai chủ sở hữu → 403; tài khoản bị khóa → 403 `account_locked` (có hiệu lực ngay, kể cả token đang dùng).
- Ứng viên chỉ thấy CV của mình; nhà tuyển dụng chỉ thấy CV thuộc đơn ứng tuyển vào tin của mình và chỉ chạy Matching cho tin của mình.

## Giới hạn đã biết

- CV dạng ảnh quét (cần OCR) chưa được hỗ trợ – báo thất bại rõ ràng.
- Nhà tuyển dụng thấy CV ở trạng thái hiện tại (không chụp lại thời điểm nộp); CV đã dùng để ứng tuyển không xóa được.
- Phân tích lại CV sẽ thay thế kỹ năng/kinh nghiệm/học vấn hiện có.
- Điểm AI và điểm Matching cơ bản trong cùng danh sách không hoàn toàn so sánh được (giao diện gắn nhãn phương pháp). Điểm chỉ mang tính tham khảo; quyết định tuyển dụng do con người đưa ra.
- Khóa nhà tuyển dụng không tự ẩn tin của họ.
- Dự án chưa có test tự động.

## Sàng lọc ứng viên

Mỗi tin tuyển dụng cấu hình số lượng cần tuyển, điểm tối thiểu, hệ số đề cử trên mỗi vị trí, trọng số kỹ năng và các kỹ năng bắt buộc. Phễu dùng Matching cơ bản để loại hồ sơ không đạt điều kiện sơ bộ trước khi gọi AI; hồ sơ đạt điểm tối thiểu được xếp hạng, với các hồ sơ hòa điểm ở vị trí cuối được giữ cùng hạng. Nhà tuyển dụng duyệt hồ sơ đề cử hoặc dự bị trước khi chuyển ứng viên sang phỏng vấn. Vùng điểm tham khảo là cao (từ 80), trung bình (từ 60 đến dưới 80), thấp (dưới 60); điểm tối thiểu vẫn cấu hình riêng cho từng tin.

### Hướng phát triển

- Sàng lọc theo cơ cấu nhân sự cần tuyển.
- Vòng phản hồi để cải thiện kết quả từ quyết định của nhà tuyển dụng.
- Kiểm toán thiên lệch trong quy trình sàng lọc.
- Kho ứng viên dự bị dùng lại giữa các tin tuyển dụng.
