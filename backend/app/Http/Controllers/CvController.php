<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ServesCvImage;
use App\Http\Requests\StoreCvRequest;
use App\Http\Requests\UploadCvRequest;
use App\Models\Application;
use App\Models\Cv;
use App\Services\CvParseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CvController extends Controller
{
    use ServesCvImage;

    private const DETAIL_RELATIONS = ['skills:id,name', 'experiences', 'educations'];

    /** Danh sách CV của tôi */
    public function index(Request $request)
    {
        $cvs = $request->user()->candidate
            ->cvs()
            ->withCount('skills')
            ->latest()
            ->get();

        return response()->json($cvs);
    }

    /** Tạo CV trực tuyến */
    public function store(StoreCvRequest $request)
    {
        $data = $request->validated();
        $candidate = $request->user()->candidate;

        $cv = DB::transaction(function () use ($data, $candidate) {
            $cv = $candidate->cvs()->create([
                'title' => $data['title'],
                'summary' => $data['summary'] ?? null,
            ]);

            $this->fillRelations($cv, $data);

            return $cv;
        });

        return response()->json([
            'message' => 'Tạo CV thành công.',
            'cv' => $cv->load(self::DETAIL_RELATIONS),
        ], 201);
    }

    /** Upload CV có sẵn (PDF/DOCX) */
    public function upload(UploadCvRequest $request)
    {
        $file = $request->file('file');
        $candidate = $request->user()->candidate;

        // Lưu vào disk 'local' (storage/app/private), không truy cập công khai được.
        $path = Storage::disk('local')->putFile('cvs', $file);

        $title = $request->input('title')
            ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        $cv = $candidate->cvs()->create([
            'title' => $title,
            'file_path' => $path,
        ]);

        return response()->json([
            'message' => 'Tải lên CV thành công.',
            'cv' => $cv,
        ], 201);
    }

    /** Xem chi tiết CV - chỉ chủ CV */
    public function show(Request $request, int $id)
    {
        $cv = $this->ownCv($request, $id);

        return response()->json($cv->load(self::DETAIL_RELATIONS));
    }

    /** Sửa CV (kể cả kết quả AI trích xuất) - chỉ chủ CV. Thay toàn bộ kỹ năng, kinh nghiệm, học vấn. */
    public function update(StoreCvRequest $request, int $id)
    {
        $cv = $this->ownCv($request, $id);
        $data = $request->validated();

        DB::transaction(function () use ($cv, $data) {
            $cv->update([
                'title' => $data['title'],
                'summary' => $data['summary'] ?? null,
            ]);

            $this->fillRelations($cv, $data);
        });

        return response()->json([
            'message' => 'Cập nhật CV thành công.',
            'cv' => $cv->fresh()->load(self::DETAIL_RELATIONS),
        ]);
    }

    /** Xóa CV - chỉ chủ CV; CV đã dùng để ứng tuyển thì không xóa được */
    public function destroy(Request $request, int $id)
    {
        $cv = $this->ownCv($request, $id);

        abort_if(
            Application::where('cv_id', $cv->id)->exists(),
            422,
            'CV này đang được dùng trong đơn ứng tuyển nên không thể xóa.'
        );

        if ($cv->file_path) {
            Storage::disk('local')->delete($cv->file_path);
        }
        if ($cv->image_path) {
            Storage::disk('local')->delete($cv->image_path);
        }

        $cv->delete();

        return response()->json(['message' => 'Đã xóa CV.']);
    }

    /** Xem ảnh đại diện của CV - chỉ chủ CV */
    public function image(Request $request, int $id)
    {
        $cv = $this->ownCv($request, $id);

        return $this->cvImageResponse($cv);
    }

    /** Xem/tải file CV gốc đã tải lên - chỉ chủ CV */
    public function file(Request $request, int $id)
    {
        $cv = $this->ownCv($request, $id);
        $disk = Storage::disk('local');

        abort_if(
            ! $cv->file_path || ! $disk->exists($cv->file_path),
            404,
            'CV này chưa có file đính kèm.'
        );

        return response()->file($disk->path($cv->file_path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /** Tải lên / cập nhật ảnh đại diện cho CV (JPG/PNG/WebP tối đa 2 MB) - chỉ chủ CV */
    public function uploadImage(Request $request, int $id)
    {
        $cv = $this->ownCv($request, $id);

        $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'image.required' => 'Vui lòng chọn tệp ảnh.',
            'image.image' => 'Tệp tải lên phải là hình ảnh hợp lệ.',
            'image.mimes' => 'Chỉ hỗ trợ ảnh định dạng JPG, JPEG, PNG hoặc WebP.',
            'image.max' => 'Kích thước ảnh không được vượt quá 2 MB.',
        ]);

        $disk = Storage::disk('local');
        $newPath = $disk->putFile('cv-images', $request->file('image'));

        if ($cv->image_path && $disk->exists($cv->image_path)) {
            $disk->delete($cv->image_path);
        }

        $cv->update(['image_path' => $newPath]);

        return response()->json([
            'message' => 'Cập nhật ảnh CV thành công.',
            'cv' => $cv->fresh()->load(self::DETAIL_RELATIONS),
        ]);
    }

    /** Xóa ảnh đại diện của CV - chỉ chủ CV */
    public function deleteImage(Request $request, int $id)
    {
        $cv = $this->ownCv($request, $id);

        if ($cv->image_path) {
            Storage::disk('local')->delete($cv->image_path);
            $cv->update(['image_path' => null]);
        }

        return response()->json([
            'message' => 'Đã xóa ảnh CV.',
            'cv' => $cv->fresh()->load(self::DETAIL_RELATIONS),
        ]);
    }

    /** UC06: phân tích CV upload bằng AI - chỉ chủ CV */
    public function parse(Request $request, CvParseService $service, int $id)
    {
        $cv = $this->ownCv($request, $id);

        abort_if(
            ! $cv->file_path,
            422,
            'Chỉ CV tải lên (PDF, DOCX hoặc ảnh) mới cần phân tích. CV trực tuyến đã có dữ liệu có cấu trúc.'
        );

        $result = $service->parse($cv);

        return response()->json([
            'message' => 'Phân tích CV thành công. Vui lòng kiểm tra và chỉnh sửa nếu cần.',
            'cv' => $cv->fresh()->load(self::DETAIL_RELATIONS),
            'unmatched_skills' => $result['unmatched_skills'],
        ]);
    }

    /** Thay kỹ năng, kinh nghiệm, học vấn của CV bằng dữ liệu đã được validate */
    private function fillRelations(Cv $cv, array $data): void
    {
        $cv->skills()->sync($data['skill_ids'] ?? []);
        $cv->experiences()->delete();
        $cv->educations()->delete();

        foreach ($data['experiences'] ?? [] as $exp) {
            $cv->experiences()->create([
                'company' => $exp['company'],
                'position' => $exp['position'],
                'years' => $exp['years'] ?? 0,
                'description' => $exp['description'] ?? null,
            ]);
        }

        foreach ($data['educations'] ?? [] as $edu) {
            $cv->educations()->create([
                'school' => $edu['school'],
                'major' => $edu['major'],
                'degree' => $edu['degree'] ?? null,
                'start_year' => $edu['start_year'] ?? null,
                'end_year' => $edu['end_year'] ?? null,
            ]);
        }
    }

    /** Lấy CV và kiểm tra quyền sở hữu; sai chủ → 403 */
    private function ownCv(Request $request, int $id): Cv
    {
        $cv = Cv::findOrFail($id);

        abort_if(
            $cv->candidate_id !== $request->user()->candidate->id,
            403,
            'Bạn không có quyền truy cập CV này.'
        );

        return $cv;
    }
}
