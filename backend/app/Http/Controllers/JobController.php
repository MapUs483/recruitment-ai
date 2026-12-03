<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesRecruiter;
use App\Http\Requests\JobRequest;
use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JobController extends Controller
{
    use ResolvesRecruiter;

    /** Tìm kiếm việc làm (công khai): chỉ trả tin đang mở và không bị Admin ẩn */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'keyword' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'skill' => ['nullable', 'integer', 'exists:skills,id'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ], [
            'skill.exists' => 'Kỹ năng lọc không tồn tại.',
            'per_page.between' => 'Số tin mỗi trang phải từ 1 đến 50.',
        ]);

        $query = Job::query()
            ->with(['company:id,name', 'skills:id,name'])
            ->where('status', 'open')
            ->where('is_hidden', false);

        if (! empty($filters['keyword'])) {
            $keyword = '%'.$this->escapeLike($filters['keyword']).'%';
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', $keyword)
                    ->orWhere('description', 'like', $keyword);
            });
        }

        if (! empty($filters['location'])) {
            $locations = array_filter(array_map('trim', explode(',', $filters['location'])));
            if (! empty($locations)) {
                $query->where(function ($q) use ($locations) {
                    foreach ($locations as $loc) {
                        $q->orWhere('location', 'like', '%'.$this->escapeLike($loc).'%');
                    }
                });
            }
        }

        if (! empty($filters['skill'])) {
            $query->whereHas('skills', fn ($q) => $q->where('skills.id', $filters['skill']));
        }

        return response()->json(
            $query->latest()->orderByDesc('id')->paginate($filters['per_page'] ?? 10)
        );
    }

    /** Chi tiết việc làm (công khai). Tin đã đóng hoặc bị Admin ẩn chỉ chủ tin xem được. */
    public function show(Request $request, int $id)
    {
        $job = Job::with(['company', 'skills:id,name'])->findOrFail($id);

        if ($job->status !== 'open' || $job->is_hidden) {
            // Route công khai nên đọc token (nếu có) thủ công để nhận ra chủ tin.
            $user = auth('api')->user();
            $isOwner = $user
                && $user->role === 'recruiter'
                && $user->recruiter
                && (int) $user->recruiter->company_id === (int) $job->company_id;

            abort_unless($isOwner, 404, 'Không tìm thấy tin tuyển dụng.');
        }

        return response()->json($job);
    }

    /** Danh sách tin của công ty tôi (cả tin đã đóng) */
    public function mine(Request $request)
    {
        $recruiter = $this->recruiter($request);

        if (! $recruiter->company_id) {
            return response()->json([]);
        }

        $jobs = Job::with('skills:id,name')
            ->withCount([
                'applications',
                'applications as submitted_applications_count' => fn ($q) => $q->where('status', 'submitted'),
            ])
            ->where('company_id', $recruiter->company_id)
            ->latest()
            ->orderByDesc('id')
            ->get();

        return response()->json($jobs);
    }

    /** Đăng tin tuyển dụng kèm kỹ năng yêu cầu */
    public function store(JobRequest $request)
    {
        $recruiter = $this->recruiter($request);

        abort_if(
            ! $recruiter->company_id,
            422,
            'Vui lòng cập nhật thông tin công ty trước khi đăng tin.'
        );

        $data = $request->validated();

        $job = DB::transaction(function () use ($data, $recruiter) {
            $job = Job::create([
                'company_id' => $recruiter->company_id,
                'title' => $data['title'],
                'description' => $data['description'],
                'location' => $data['location'] ?? null,
                'salary' => $data['salary'] ?? null,
                'status' => $data['status'] ?? 'open',
                'openings' => $data['openings'] ?? 1,
                'min_score' => $data['min_score'] ?? 60,
                'shortlist_ratio' => $data['shortlist_ratio'] ?? 3,
            ]);

            $job->skills()->sync($this->skillPayload($data['skills']));

            return $job;
        });

        return response()->json([
            'message' => 'Đăng tin tuyển dụng thành công.',
            'job' => $job->load('skills:id,name'),
        ], 201);
    }

    /** Sửa tin - chỉ chủ tin */
    public function update(JobRequest $request, int $id)
    {
        $job = $this->ownJob($request, $id);
        $data = $request->validated();

        DB::transaction(function () use ($job, $data) {
            $job->update([
                'title' => $data['title'],
                'description' => $data['description'],
                'location' => $data['location'] ?? null,
                'salary' => $data['salary'] ?? null,
                'status' => $data['status'] ?? $job->status,
                'openings' => $data['openings'] ?? $job->openings,
                'min_score' => $data['min_score'] ?? $job->min_score,
                'shortlist_ratio' => $data['shortlist_ratio'] ?? $job->shortlist_ratio,
            ]);

            $job->skills()->sync($this->skillPayload($data['skills']));
        });

        return response()->json([
            'message' => 'Cập nhật tin tuyển dụng thành công.',
            'job' => $job->load('skills:id,name'),
        ]);
    }

    /** Xóa tin - chỉ chủ tin */
    public function destroy(Request $request, int $id)
    {
        $job = $this->ownJob($request, $id);
        $job->delete();

        return response()->json(['message' => 'Đã xóa tin tuyển dụng.']);
    }

    /** Lấy tin và kiểm tra quyền sở hữu; sai chủ → 403 */
    private function ownJob(Request $request, int $id): Job
    {
        $recruiter = $this->recruiter($request);
        $job = Job::findOrFail($id);

        abort_if(
            (int) $job->company_id !== (int) $recruiter->company_id,
            403,
            'Bạn không có quyền thao tác với tin tuyển dụng này.'
        );

        return $job;
    }

    /** [{skill_id, importance}] → mảng cho sync(): [skill_id => ['importance' => n]] */
    private function skillPayload(array $skills): array
    {
        $payload = [];

        foreach ($skills as $item) {
            $payload[$item['skill_id']] = [
                'importance' => $item['importance'] ?? 2,
                'required' => $item['required'] ?? false,
            ];
        }

        return $payload;
    }

    /** Escape ký tự đặc biệt của LIKE để từ khóa chứa % hoặc _ không khớp bừa */
    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
