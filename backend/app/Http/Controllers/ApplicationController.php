<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesRecruiter;
use App\Http\Controllers\Concerns\ServesCvImage;
use App\Models\Application;
use App\Models\Cv;
use App\Models\Job;
use App\Models\MatchingResult;
use App\Services\CvTextExtractor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ApplicationController extends Controller
{
    use ResolvesRecruiter;
    use ServesCvImage;

    /** Trạng thái nhà tuyển dụng được đặt ("Đã nộp" chỉ là trạng thái ban đầu) */
    private const RECRUITER_STATUSES = ['reviewing', 'interview', 'rejected', 'accepted'];

    /** UC09 - Ứng tuyển */
    public function store(Request $request)
    {
        $candidate = $request->user()->candidate;
        abort_if(! $candidate, 403, 'Tài khoản chưa có hồ sơ ứng viên.');

        // Luồng thay thế: chưa có CV thì yêu cầu tạo hoặc upload.
        abort_if(
            $candidate->cvs()->doesntExist(),
            422,
            'Bạn chưa có CV. Vui lòng tạo hoặc tải lên CV trước khi ứng tuyển.'
        );

        $data = $request->validate([
            'job_id' => ['required', 'integer', 'exists:jobs,id'],
            'cv_id' => ['required', 'integer'],
        ], [
            'job_id.required' => 'Vui lòng chọn việc làm.',
            'job_id.exists' => 'Việc làm không tồn tại.',
            'cv_id.required' => 'Vui lòng chọn CV để ứng tuyển.',
        ]);

        $job = Job::findOrFail($data['job_id']);
        abort_if(
            $job->status !== 'open' || $job->is_hidden,
            422,
            'Tin tuyển dụng này đã đóng hoặc không còn khả dụng, không thể ứng tuyển.'
        );

        // Không phân biệt "không tồn tại" và "của người khác" để không lộ mã CV.
        $cv = Cv::find($data['cv_id']);
        abort_if(! $cv || $cv->candidate_id !== $candidate->id, 403, 'CV không hợp lệ.');

        abort_if(
            Application::where('job_id', $job->id)->where('candidate_id', $candidate->id)->exists(),
            409,
            'Bạn đã ứng tuyển việc làm này rồi.'
        );

        try {
            $application = Application::create([
                'job_id' => $job->id,
                'candidate_id' => $candidate->id,
                'cv_id' => $cv->id,
                'status' => 'submitted',
                'applied_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Hai yêu cầu đến cùng lúc: ràng buộc duy nhất của CSDL chặn bản thứ hai.
            abort(409, 'Bạn đã ứng tuyển việc làm này rồi.');
        }

        return response()->json([
            'message' => 'Ứng tuyển thành công.',
            'application' => $application->load('job:id,title'),
        ], 201);
    }

    /** UC10 - Danh sách đơn ứng tuyển của tôi */
    public function mine(Request $request)
    {
        $candidate = $request->user()->candidate;
        abort_if(! $candidate, 403, 'Tài khoản chưa có hồ sơ ứng viên.');

        $applications = Application::with(['job.company:id,name', 'cv:id,title'])
            ->where('candidate_id', $candidate->id)
            ->latest('applied_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Application $a) => [
                'id' => $a->id,
                'status' => $a->status,
                'status_label' => $a->status_label,
                'applied_at' => $a->applied_at,
                'job' => [
                    'id' => $a->job->id,
                    'title' => $a->job->title,
                    'location' => $a->job->location,
                    'status' => $a->job->status,
                    'company' => $a->job->company?->name,
                ],
                'cv' => ['id' => $a->cv->id, 'title' => $a->cv->title],
            ]);

        return response()->json($applications);
    }

    /** UC14 - Danh sách ứng viên của một tin (chủ tin), hỗ trợ lọc đa tiêu chí và sắp xếp theo điểm Matching */
    public function forJob(Request $request, int $id)
    {
        $job = $this->ownedJob($request, $id);
        [$query, $filters, $sort, $search] = $this->buildJobApplicationsQuery($request, $job);

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : null;

        if ($perPage !== null) {
            $paginator = $query->paginate($perPage);
            $applications = $paginator->getCollection()
                ->map(fn (Application $a) => $this->formatJobApplication($a))
                ->values();
            $pagination = [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ];
        } else {
            $applications = $query->get()
                ->map(fn (Application $a) => $this->formatJobApplication($a))
                ->values();
            $pagination = null;
        }

        return response()->json([
            'job' => ['id' => $job->id, 'title' => $job->title, 'status' => $job->status],
            'filters' => [
                'min_score' => $filters['min_score'] ?? null,
                'sort' => $sort,
                'status' => $filters['status'] ?? null,
                'search' => $search !== '' ? $search : null,
                'skill_id' => isset($filters['skill_id']) ? (int) $filters['skill_id'] : null,
                'parse_status' => $filters['parse_status'] ?? null,
            ],
            'applications' => $applications,
            'pagination' => $pagination,
        ]);
    }

    /** Xuất danh sách ứng viên (theo bộ lọc hiện tại) ra CSV UTF-8 có BOM cho Excel */
    public function exportCsv(Request $request, int $id)
    {
        $job = $this->ownedJob($request, $id);
        [$query] = $this->buildJobApplicationsQuery($request, $job);

        return response()->stream(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'ID',
                'Ung vien',
                'Email',
                'Dien thoai',
                'CV',
                'Trang thai',
                'Diem',
                'Phuong phap',
                'Tang sang loc',
                'Ky nang',
                'Ghi chu',
                'Ngay nop',
            ]);

            foreach ($query->lazy(200) as $a) {
                fputcsv($handle, [
                    $a->id,
                    $a->candidate?->user?->name ?? '',
                    $a->candidate?->user?->email ?? '',
                    $a->candidate?->phone ?? '',
                    $a->cv?->title ?? '',
                    $a->status_label,
                    $a->match_score === null ? '' : (string) (float) $a->match_score,
                    $a->match_method ?? '',
                    $a->screening_stage ?? '',
                    $a->cv?->skills?->pluck('name')->implode(', ') ?? '',
                    $a->recruiter_note ?? '',
                    $a->applied_at?->format('Y-m-d H:i:s') ?? '',
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ung-vien-job-'.$job->id.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Tạo query lọc/sắp xếp ứng viên theo tin tuyển dụng (dùng chung cho danh sách và xuất CSV). */
    private function buildJobApplicationsQuery(Request $request, Job $job): array
    {
        $filters = $request->validate([
            'min_score' => ['nullable', 'numeric', 'between:0,100'],
            'sort' => ['nullable', 'in:score_desc,score_asc,newest'],
            'status' => ['nullable', 'in:submitted,'.implode(',', self::RECRUITER_STATUSES)],
            'search' => ['nullable', 'string', 'max:100'],
            'skill_id' => ['nullable', 'integer', 'exists:skills,id'],
            'parse_status' => ['nullable', 'in:pending,success,failed'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'min_score.numeric' => 'Ngưỡng điểm phải là số.',
            'min_score.between' => 'Ngưỡng điểm phải từ 0 đến 100.',
            'sort.in' => 'Cách sắp xếp không hợp lệ.',
            'status.in' => 'Trạng thái lọc không hợp lệ.',
            'skill_id.exists' => 'Kỹ năng lọc không tồn tại.',
            'parse_status.in' => 'Trạng thái phân tích CV không hợp lệ.',
            'page.integer' => 'Trang không hợp lệ.',
            'page.min' => 'Trang phải lớn hơn hoặc bằng 1.',
            'per_page.integer' => 'Số dòng mỗi trang không hợp lệ.',
            'per_page.min' => 'Số dòng mỗi trang tối thiểu là 1.',
            'per_page.max' => 'Số dòng mỗi trang tối đa là 100.',
        ]);

        $sort = $filters['sort'] ?? 'newest';
        $search = isset($filters['search']) ? trim($filters['search']) : '';

        $query = Application::query()
            ->select(
                'applications.*',
                'mr.score as match_score',
                'mr.method as match_method',
                'mr.stage as screening_stage'
            )
            ->leftJoin('matching_results as mr', function ($join) {
                $join->on('mr.job_id', '=', 'applications.job_id')
                    ->on('mr.cv_id', '=', 'applications.cv_id');
            })
            ->where('applications.job_id', $job->id)
            ->with([
                'candidate.user:id,name,email',
                'cv:id,title,file_path,parse_status',
                'cv.skills:id,name',
            ]);

        if (! empty($filters['status'])) {
            $query->where('applications.status', $filters['status']);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = "%{$escaped}%";
            $query->where(function ($q) use ($like) {
                $q->whereHas('candidate.user', function ($uq) use ($like) {
                    $uq->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                })->orWhereHas('cv', function ($cq) use ($like) {
                    $cq->where('title', 'like', $like);
                });
            });
        }

        if (! empty($filters['skill_id'])) {
            $skillId = (int) $filters['skill_id'];
            $query->whereHas('cv.skills', fn ($sq) => $sq->where('skills.id', $skillId));
        }

        if (! empty($filters['parse_status'])) {
            $query->whereHas('cv', fn ($cq) => $cq->where('parse_status', $filters['parse_status']));
        }

        // Lọc theo ngưỡng: hồ sơ chưa có điểm không đạt ngưỡng nên bị loại.
        if (isset($filters['min_score'])) {
            $query->where('mr.score', '>=', $filters['min_score']);
        }

        if ($sort === 'score_desc') {
            // Điểm giảm dần; hồ sơ chưa có điểm xếp cuối.
            $query->orderByRaw('mr.score IS NULL')->orderByDesc('mr.score');
        } elseif ($sort === 'score_asc') {
            // Điểm tăng dần; hồ sơ chưa có điểm xếp cuối.
            $query->orderByRaw('mr.score IS NULL')->orderBy('mr.score');
        }

        $query->orderByDesc('applications.applied_at')->orderByDesc('applications.id');

        return [$query, $filters, $sort, $search];
    }

    private function formatJobApplication(Application $a): array
    {
        return [
            'id' => $a->id,
            'status' => $a->status,
            'status_label' => $a->status_label,
            'applied_at' => $a->applied_at,
            'recruiter_note' => $a->recruiter_note,
            'candidate' => [
                'name' => $a->candidate->user->name,
                'email' => $a->candidate->user->email,
                'phone' => $a->candidate->phone,
            ],
            'cv' => [
                'id' => $a->cv->id,
                'title' => $a->cv->title,
                'is_uploaded' => $a->cv->is_uploaded,
                'parse_status' => $a->cv->parse_status,
                'skills' => $a->cv->skills->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            ],
            'matching' => $a->match_score === null ? null : [
                'score' => (float) $a->match_score,
                'method' => $a->match_method,
                'stage' => $a->screening_stage,
            ],
        ];
    }

    /** UC14 - Cập nhật trạng thái hồ sơ (chủ tin) */
    public function updateStatus(Request $request, int $id)
    {
        $application = $this->ownedApplication($request, $id);

        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', self::RECRUITER_STATUSES)],
        ], [
            'status.required' => 'Vui lòng chọn trạng thái.',
            'status.in' => 'Trạng thái không hợp lệ.',
        ]);

        $error = $this->applyStatusUpdate($application, $data['status']);
        abort_if($error !== null, 422, $error);

        $application->refresh();

        return response()->json([
            'message' => 'Đã cập nhật trạng thái hồ sơ.',
            'application' => [
                'id' => $application->id,
                'status' => $application->status,
                'status_label' => $application->status_label,
            ],
        ]);
    }

    /** Cập nhật trạng thái hàng loạt cho nhiều đơn ứng tuyển của một tin */
    public function bulkUpdateStatus(Request $request, int $id)
    {
        $job = $this->ownedJob($request, $id);

        $data = $request->validate([
            'application_ids' => ['required', 'array', 'min:1', 'max:200'],
            'application_ids.*' => ['integer'],
            'status' => ['required', 'in:'.implode(',', self::RECRUITER_STATUSES)],
        ], [
            'application_ids.required' => 'Vui lòng chọn ít nhất một hồ sơ.',
            'application_ids.min' => 'Vui lòng chọn ít nhất một hồ sơ.',
            'status.required' => 'Vui lòng chọn trạng thái.',
            'status.in' => 'Trạng thái không hợp lệ.',
        ]);

        $applications = Application::where('job_id', $job->id)
            ->whereIn('id', $data['application_ids'])
            ->get();

        $updated = 0;
        $skipped = 0;
        $firstReason = null;

        foreach ($applications as $application) {
            $reason = $this->applyStatusUpdate($application, $data['status']);
            if ($reason === null) {
                $updated++;
            } else {
                $skipped++;
                $firstReason ??= $reason;
            }
        }

        abort_if($updated === 0 && $skipped > 0, 422, $firstReason);

        $message = $skipped > 0
            ? "Đã cập nhật {$updated} hồ sơ ({$skipped} hồ sơ bị bỏ qua: {$firstReason})."
            : "Đã cập nhật trạng thái cho {$updated} hồ sơ.";

        return response()->json([
            'message' => $message,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }

    private function applyStatusUpdate(Application $application, string $newStatus): ?string
    {
        $matchingResult = MatchingResult::where('job_id', $application->job_id)
            ->where('cv_id', $application->cv_id)
            ->first();

        if ($newStatus === 'interview' && $matchingResult && $matchingResult->stage !== 'unprocessed') {
            if ($matchingResult->stage !== 'reviewed') {
                return 'Nhà tuyển dụng cần duyệt hồ sơ trong phễu sàng lọc trước khi chuyển phỏng vấn.';
            }
        }

        DB::transaction(function () use ($application, $matchingResult, $newStatus) {
            $application->update(['status' => $newStatus]);

            if (! $matchingResult || $matchingResult->stage === 'unprocessed') {
                return;
            }

            if ($newStatus === 'interview') {
                $matchingResult->update(['stage' => 'interview']);
            } elseif ($newStatus === 'reviewing' && in_array($matchingResult->stage, ['shortlisted', 'reserve'], true)) {
                $matchingResult->update(['stage' => 'reviewed']);
            } elseif ($newStatus === 'rejected') {
                $matchingResult->update(['stage' => 'rejected']);
            }
        });

        return null;
    }

    /** Cập nhật ghi chú của nhà tuyển dụng trên đơn ứng tuyển */
    public function updateNote(Request $request, int $id)
    {
        $application = $this->ownedApplication($request, $id);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'note.string' => 'Ghi chú phải là chuỗi ký tự.',
            'note.max' => 'Ghi chú tối đa 2000 ký tự.',
        ]);

        $application->update([
            'recruiter_note' => $data['note'] ?? null,
        ]);

        return response()->json([
            'message' => 'Đã lưu ghi chú hồ sơ.',
            'application' => [
                'id' => $application->id,
                'recruiter_note' => $application->recruiter_note,
            ],
        ]);
    }

    /** UC15 - Xem CV đã nộp (chủ tin) */
    public function cv(Request $request, int $id)
    {
        $application = $this->ownedApplication($request, $id);

        $cv = $application->cv()
            ->with(['skills:id,name', 'experiences', 'educations'])
            ->firstOrFail()
            ->makeVisible('raw_text');

        $disk = Storage::disk('local');
        $isPdf = false;
        if ($cv->file_path && $disk->exists($cv->file_path)) {
            $isPdf = CvTextExtractor::detectType($disk->path($cv->file_path)) === 'pdf';
        }
        $cv->setAttribute('is_pdf', $isPdf);

        $candidate = $application->candidate()->with('user:id,name,email')->firstOrFail();

        $matchingResult = MatchingResult::where('job_id', $application->job_id)
            ->where('cv_id', $application->cv_id)
            ->first();

        $orderedIds = Application::where('job_id', $application->job_id)
            ->orderByDesc('applied_at')
            ->orderByDesc('id')
            ->pluck('id')
            ->values();
        $currentIndex = $orderedIds->search($application->id);
        $prevApplicationId = ($currentIndex !== false && $currentIndex > 0)
            ? (int) $orderedIds[$currentIndex - 1]
            : null;
        $nextApplicationId = ($currentIndex !== false && $currentIndex < $orderedIds->count() - 1)
            ? (int) $orderedIds[$currentIndex + 1]
            : null;

        return response()->json([
            'application' => [
                'id' => $application->id,
                'status' => $application->status,
                'status_label' => $application->status_label,
                'applied_at' => $application->applied_at,
                'recruiter_note' => $application->recruiter_note,
            ],
            'job' => ['id' => $application->job->id, 'title' => $application->job->title],
            'candidate' => [
                'name' => $candidate->user->name,
                'email' => $candidate->user->email,
                'phone' => $candidate->phone,
            ],
            'cv' => $cv,
            'matching' => $matchingResult ? [
                'score' => $matchingResult->score,
                'method' => $matchingResult->method,
                'stage' => $matchingResult->stage,
                'rank' => $matchingResult->rank,
                'skill_score' => $matchingResult->skill_score,
                'experience_score' => $matchingResult->experience_score,
                'education_score' => $matchingResult->education_score,
                'matched_skills' => $matchingResult->matched_skills,
                'missing_skills' => $matchingResult->missing_skills,
                'matched_criteria' => $matchingResult->matched_criteria,
                'missing_criteria' => $matchingResult->missing_criteria,
                'explanation' => $matchingResult->explanation,
                'confidence' => $matchingResult->confidence,
                'eligibility_reason' => $matchingResult->eligibility_reason,
            ] : null,
            'neighbors' => [
                'prev_application_id' => $prevApplicationId,
                'next_application_id' => $nextApplicationId,
            ],
        ]);
    }

    /** UC15 - Tải file CV upload (chủ tin) */
    public function cvFile(Request $request, int $id)
    {
        $application = $this->ownedApplication($request, $id);
        $cv = $application->cv;
        $disk = Storage::disk('local');

        abort_if(
            ! $cv->file_path || ! $disk->exists($cv->file_path),
            404,
            'CV này không có file đính kèm.'
        );

        $extension = CvTextExtractor::detectType($disk->path($cv->file_path))
            ?? (pathinfo($cv->file_path, PATHINFO_EXTENSION) ?: 'bin');

        $filename = (Str::slug($cv->title) ?: 'cv').'.'.$extension;

        if ($request->boolean('inline')) {
            return $disk->response($cv->file_path, $filename, [
                'Content-Type' => $extension === 'pdf' ? 'application/pdf' : 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $response = $disk->download($cv->file_path, $filename);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /** Xem ảnh đại diện CV của ứng viên (chủ tin) */
    public function cvImage(Request $request, int $id)
    {
        $application = $this->ownedApplication($request, $id);

        return $this->cvImageResponse($application->cv);
    }

    /** Lấy tin tuyển dụng thuộc công ty mình; sai chủ → 403 */
    private function ownedJob(Request $request, int $id): Job
    {
        $recruiter = $this->recruiter($request);
        $job = Job::findOrFail($id);

        abort_if(
            (int) $job->company_id !== (int) $recruiter->company_id,
            403,
            'Bạn không có quyền xem ứng viên của tin tuyển dụng này.'
        );

        return $job;
    }

    /** Lấy đơn và kiểm tra đơn thuộc tin của công ty mình; sai chủ → 403 */
    private function ownedApplication(Request $request, int $id): Application
    {
        $recruiter = $this->recruiter($request);
        $application = Application::with('job')->findOrFail($id);

        abort_if(
            (int) $application->job->company_id !== (int) $recruiter->company_id,
            403,
            'Bạn không có quyền với đơn ứng tuyển này.'
        );

        return $application;
    }
}
