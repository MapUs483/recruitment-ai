<?php
namespace App\Http\Controllers;

use App\Exceptions\AiServiceException;
use App\Http\Controllers\Concerns\ResolvesRecruiter;
use App\Models\Application;
use App\Models\Job;
use App\Models\MatchingResult;
use App\Services\ScreeningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScreeningController extends Controller
{
    use ResolvesRecruiter;

    public function run(Request $request, int $id, ScreeningService $screening)
    {
        $job = $this->ownJob($request, $id);
        $data = $request->validate([
            'rescreen' => ['nullable', 'boolean'],
        ]);

        try {
            $summary = $screening->run($job, (bool) ($data['rescreen'] ?? false));
        } catch (AiServiceException) {
            return response()->json([
                'message' => 'AI Service tạm thời không khả dụng. Các kết quả đã ghi nhận được giữ lại; vui lòng thử chạy sàng lọc lại.',
            ], 503);
        }

        return response()->json(array_merge(
            $this->resultsFor($job),
            ['processed' => $summary['processed']]
        ));
    }

    public function index(Request $request, int $id)
    {
        $job = $this->ownJob($request, $id);
        $filters = $request->validate([
            'stage' => ['nullable', 'in:scored,mandatory_failed,below_threshold,shortlisted,reserve,reviewed,interview,rejected'],
        ]);

        return response()->json($this->resultsFor($job, $filters['stage'] ?? null));
    }

    public function review(Request $request, int $id, int $applicationId)
    {
        $job = $this->ownJob($request, $id);
        $data = $request->validate([
            'decision' => ['required', 'in:reviewed,reserve,rejected'],
        ]);

        $application = $this->ownedApplication($job, $applicationId);
        $error = $this->applyReview($job, $application, $data['decision']);
        abort_if($error !== null, 422, $error);

        return response()->json(['message' => 'Đã cập nhật quyết định duyệt hồ sơ.']);
    }

    public function bulkReview(Request $request, int $id)
    {
        $job = $this->ownJob($request, $id);
        $data = $request->validate([
            'application_ids' => ['required', 'array', 'min:1', 'max:200'],
            'application_ids.*' => ['integer'],
            'decision' => ['required', 'in:reviewed,reserve,rejected'],
        ]);

        $applications = Application::where('job_id', $job->id)
            ->whereIn('id', $data['application_ids'])
            ->get();

        $updated = 0;
        $skipped = 0;
        $firstReason = null;

        foreach ($applications as $application) {
            $reason = $this->applyReview($job, $application, $data['decision']);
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
            : "Đã cập nhật quyết định cho {$updated} hồ sơ.";

        return response()->json([
            'message' => $message,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }

    public function interview(Request $request, int $id, int $applicationId)
    {
        $job = $this->ownJob($request, $id);
        $application = $this->ownedApplication($job, $applicationId);
        $error = $this->applyInterview($job, $application);
        abort_if($error !== null, 422, $error);

        return response()->json(['message' => 'Đã chuyển ứng viên sang vòng phỏng vấn.']);
    }

    public function bulkInterview(Request $request, int $id)
    {
        $job = $this->ownJob($request, $id);
        $data = $request->validate([
            'application_ids' => ['required', 'array', 'min:1', 'max:200'],
            'application_ids.*' => ['integer'],
        ]);

        $applications = Application::where('job_id', $job->id)
            ->whereIn('id', $data['application_ids'])
            ->get();

        $updated = 0;
        $skipped = 0;
        $firstReason = null;

        foreach ($applications as $application) {
            $reason = $this->applyInterview($job, $application);
            if ($reason === null) {
                $updated++;
            } else {
                $skipped++;
                $firstReason ??= $reason;
            }
        }

        abort_if($updated === 0 && $skipped > 0, 422, $firstReason);

        $message = $skipped > 0
            ? "Đã chuyển {$updated} ứng viên sang phỏng vấn ({$skipped} hồ sơ bị bỏ qua: {$firstReason})."
            : "Đã chuyển {$updated} ứng viên sang vòng phỏng vấn.";

        return response()->json([
            'message' => $message,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }

    private function applyReview(Job $job, Application $application, string $decision): ?string
    {
        $result = MatchingResult::where('job_id', $job->id)
            ->where('cv_id', $application->cv_id)
            ->first();

        if (! $result || ! in_array($result->stage, ['shortlisted', 'reserve'], true)) {
            return 'Chỉ có thể duyệt hồ sơ trong danh sách đề cử hoặc dự bị.';
        }

        DB::transaction(function () use ($decision, $application, $result) {
            $result->update(['stage' => $decision]);

            if (in_array($decision, ['reviewed', 'reserve'], true)) {
                $application->update(['status' => 'reviewing']);
            } elseif ($decision === 'rejected') {
                $application->update(['status' => 'rejected']);
            }
        });

        return null;
    }

    private function applyInterview(Job $job, Application $application): ?string
    {
        $result = MatchingResult::where('job_id', $job->id)
            ->where('cv_id', $application->cv_id)
            ->first();

        if (! $result || $result->stage !== 'reviewed') {
            return 'Nhà tuyển dụng cần duyệt hồ sơ trước khi chuyển phỏng vấn.';
        }

        DB::transaction(function () use ($application, $result) {
            $application->update(['status' => 'interview']);
            $result->update(['stage' => 'interview']);
        });

        return null;
    }

    private function resultsFor(Job $job, ?string $stage = null): array
    {
        $base = MatchingResult::query()
            ->join('applications', function ($join) use ($job) {
                $join->on('applications.job_id', '=', 'matching_results.job_id')
                    ->on('applications.cv_id', '=', 'matching_results.cv_id')
                    ->where('applications.job_id', $job->id);
            })
            ->join('cvs', 'cvs.id', '=', 'matching_results.cv_id')
            ->join('candidates', 'candidates.id', '=', 'applications.candidate_id')
            ->join('users', 'users.id', '=', 'candidates.user_id')
            ->where('matching_results.stage', '!=', 'unprocessed')
            ->select([
                'matching_results.*',
                'applications.id as application_id',
                'applications.status as application_status',
                'users.name as candidate_name',
                'cvs.title as cv_title',
            ]);

        $counts = MatchingResult::query()
            ->join('applications', function ($join) use ($job) {
                $join->on('applications.job_id', '=', 'matching_results.job_id')
                    ->on('applications.cv_id', '=', 'matching_results.cv_id');
            })
            ->where('matching_results.job_id', $job->id)
            ->where('matching_results.stage', '!=', 'unprocessed')
            ->selectRaw('matching_results.stage, COUNT(*) as total')
            ->groupBy('matching_results.stage')
            ->pluck('total', 'matching_results.stage')
            ->all();

        if ($stage) {
            $base->where('matching_results.stage', $stage);
        }

        $results = $base->orderByRaw('matching_results.rank IS NULL')
            ->orderBy('matching_results.rank')
            ->orderByDesc('matching_results.score')
            ->get()
            ->map(fn (MatchingResult $result) => [
                'application_id' => $result->application_id,
                'cv_id' => $result->cv_id,
                'candidate_name' => $result->candidate_name,
                'cv_title' => $result->cv_title,
                'application_status' => $result->application_status,
                'score' => $result->score,
                'method' => $result->method,
                'stage' => $result->stage,
                'rank' => $result->rank,
                'confidence' => $result->confidence,
                'eligibility_reason' => $result->eligibility_reason,
                'skill_score' => $result->skill_score,
                'experience_score' => $result->experience_score,
                'education_score' => $result->education_score,
                'matched_skills' => $result->matched_skills,
                'missing_skills' => $result->missing_skills,
                'matched_criteria' => $result->matched_criteria ?? [],
                'missing_criteria' => $result->missing_criteria ?? [],
                'explanation' => $result->explanation,
            ]);

        $eligible = (int) ($counts['shortlisted'] ?? 0)
            + (int) ($counts['reserve'] ?? 0)
            + (int) ($counts['reviewed'] ?? 0)
            + (int) ($counts['interview'] ?? 0);

        return [
            'job' => [
                'id' => $job->id,
                'title' => $job->title,
                'openings' => $job->openings,
                'min_score' => $job->min_score,
                'shortlist_ratio' => $job->shortlist_ratio,
            ],
            'thresholds' => [
                'high' => 80,
                'medium' => 60,
                'minimum' => $job->min_score,
            ],
            'counts' => $counts,
            'eligible' => $eligible,
            'target' => $job->openings * $job->shortlist_ratio,
            'shortfall' => max(0, ($job->openings * $job->shortlist_ratio) - $eligible),
            'stage_filter' => $stage,
            'results' => $results,
        ];
    }

    private function ownJob(Request $request, int $id): Job
    {
        $recruiter = $this->recruiter($request);
        $job = Job::findOrFail($id);

        abort_if(
            (int) $job->company_id !== (int) $recruiter->company_id,
            403,
            'Bạn không có quyền sàng lọc tin tuyển dụng này.'
        );

        return $job;
    }

    private function ownedApplication(Job $job, int $applicationId): Application
    {
        return Application::where('job_id', $job->id)->findOrFail($applicationId);
    }
}
