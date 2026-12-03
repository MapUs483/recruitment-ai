<?php
namespace App\Http\Controllers;

use App\Exceptions\AiServiceException;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\Cv;
use App\Models\Job;
use App\Services\MatchingService;
use Illuminate\Http\Request;

/** Gợi ý việc làm và kiểm tra độ phù hợp bằng AI dành cho Ứng viên. */
class CandidateMatchingController extends Controller
{
    /** Gợi ý các tin tuyển dụng đang mở phù hợp nhất với CV của ứng viên. */
    public function recommendations(Request $request, MatchingService $matching)
    {
        $filters = $request->validate([
            'cv_id' => ['nullable', 'integer', 'exists:cvs,id'],
            'limit' => ['nullable', 'integer', 'between:1,20'],
        ], [
            'cv_id.exists' => 'CV không tồn tại.',
            'limit.between' => 'Số lượng gợi ý phải từ 1 đến 20.',
        ]);

        $candidate = $request->user()->candidate;
        abort_if(! $candidate, 404, 'Không tìm thấy hồ sơ ứng viên.');

        $cv = $this->resolveCandidateCv($candidate, $filters['cv_id'] ?? null);

        if (! $cv) {
            return response()->json([
                'cv' => null,
                'recommendations' => [],
                'notice' => 'Bạn chưa có CV nào. Hãy tạo CV hoặc tải file CV lên để nhận gợi ý việc làm phù hợp.',
            ]);
        }

        $cvSummary = [
            'id' => $cv->id,
            'title' => $cv->title,
            'is_uploaded' => $cv->is_uploaded,
            'parse_status' => $cv->parse_status,
            'skills_count' => $cv->skills->count(),
        ];

        if ($cv->skills->isEmpty()) {
            $notice = ($cv->is_uploaded && $cv->parse_status !== 'success')
                ? 'CV tải lên chưa được phân tích kỹ năng. Hãy mở CV và bấm "Phân tích CV bằng AI" để nhận gợi ý việc làm phù hợp.'
                : 'CV này chưa có kỹ năng nào. Hãy cập nhật kỹ năng vào CV để hệ thống gợi ý việc làm phù hợp.';

            return response()->json([
                'cv' => $cvSummary,
                'recommendations' => [],
                'notice' => $notice,
            ]);
        }

        $appliedJobIds = Application::whereIn('cv_id', $candidate->cvs()->pluck('id'))
            ->pluck('job_id')
            ->flip();

        $limit = (int) ($filters['limit'] ?? 10);

        $recommendations = Job::query()
            ->with(['company:id,name', 'skills:id,name'])
            ->where('status', 'open')
            ->where('is_hidden', false)
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->map(function (Job $job) use ($matching, $cv, $appliedJobIds) {
                $basic = $matching->basic($job, $cv);
                if ($basic === null || $basic['matched_count'] === 0) {
                    return null;
                }

                return [
                    'job' => [
                        'id' => $job->id,
                        'title' => $job->title,
                        'location' => $job->location,
                        'salary' => $job->salary,
                        'created_at' => $job->created_at,
                        'company' => $job->company,
                        'skills' => $job->skills,
                    ],
                    'score' => $basic['score'],
                    'matched_count' => $basic['matched_count'],
                    'total_required' => $basic['total_required'],
                    'matched_skills' => $basic['matched_skills'],
                    'missing_skills' => $basic['missing_skills'],
                    'applied' => $appliedJobIds->has($job->id),
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b) {
                return [$b['score'], $b['matched_count'], $b['job']['id']]
                    <=> [$a['score'], $a['matched_count'], $a['job']['id']];
            })
            ->take($limit)
            ->values();

        return response()->json([
            'cv' => $cvSummary,
            'recommendations' => $recommendations,
            'notice' => $recommendations->isEmpty()
                ? 'Chưa tìm thấy tin tuyển dụng đang mở nào khớp với kỹ năng trong CV này.'
                : null,
        ]);
    }

    /** Ứng viên dùng AI đánh giá độ phù hợp giữa CV của mình với một tin tuyển dụng đang mở. */
    public function ai(Request $request, MatchingService $matching)
    {
        $data = $request->validate([
            'job_id' => ['required', 'integer', 'exists:jobs,id'],
            'cv_id' => ['required', 'integer', 'exists:cvs,id'],
        ], [
            'job_id.required' => 'Vui lòng chọn tin tuyển dụng.',
            'job_id.exists' => 'Tin tuyển dụng không tồn tại.',
            'cv_id.required' => 'Vui lòng chọn CV.',
            'cv_id.exists' => 'CV không tồn tại.',
        ]);

        $candidate = $request->user()->candidate;
        abort_if(! $candidate, 404, 'Không tìm thấy hồ sơ ứng viên.');

        $job = Job::with('skills:id,name')
            ->where('status', 'open')
            ->where('is_hidden', false)
            ->find($data['job_id']);

        abort_if(! $job, 404, 'Không tìm thấy tin tuyển dụng đang mở.');

        $cv = Cv::with(['skills:id,name', 'experiences', 'educations'])->findOrFail($data['cv_id']);

        abort_if(
            (int) $cv->candidate_id !== (int) $candidate->id,
            403,
            'Bạn chỉ có thể kiểm tra độ phù hợp bằng CV của chính mình.'
        );

        abort_if(
            $cv->is_uploaded && $cv->parse_status !== 'success',
            422,
            'CV tải lên chưa được phân tích nên chưa thể chấm điểm bằng AI. Hãy mở CV và bấm "Phân tích CV bằng AI" trước.'
        );

        try {
            return response()->json($matching->evaluateAi($job, $cv) + ['fallback' => false]);
        } catch (AiServiceException) {
            $basic = $matching->basic($job, $cv);

            abort_if(
                $basic === null,
                503,
                'Dịch vụ AI tạm thời không khả dụng và chưa đủ dữ liệu kỹ năng để tính Matching cơ bản. Vui lòng thử lại sau.'
            );

            return response()->json($basic + [
                'fallback' => true,
                'notice' => 'Dịch vụ AI tạm thời không khả dụng. Đang hiển thị Matching cơ bản theo kỹ năng.',
            ]);
        }
    }

    private function resolveCandidateCv(Candidate $candidate, ?int $cvId): ?Cv
    {
        if ($cvId !== null) {
            $cv = Cv::with(['skills:id,name', 'experiences', 'educations'])->findOrFail($cvId);

            abort_if(
                (int) $cv->candidate_id !== (int) $candidate->id,
                403,
                'Bạn không có quyền xem gợi ý cho CV này.'
            );

            return $cv;
        }

        return $candidate->cvs()
            ->with(['skills:id,name', 'experiences', 'educations'])
            ->latest()
            ->first();
    }
}
