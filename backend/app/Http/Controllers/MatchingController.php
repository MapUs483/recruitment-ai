<?php
namespace App\Http\Controllers;

use App\Exceptions\AiServiceException;
use App\Http\Controllers\Concerns\ResolvesRecruiter;
use App\Models\Application;
use App\Models\Cv;
use App\Models\Job;
use App\Services\MatchingService;
use Illuminate\Http\Request;

class MatchingController extends Controller
{
    use ResolvesRecruiter;

    /** Matching cơ bản (Sprint 2): theo tỷ lệ kỹ năng khớp */
    public function basic(Request $request, MatchingService $matching)
    {
        [$job, $cv] = $this->resolvePair($request);

        $result = $matching->basic($job, $cv);

        abort_if(
            $result === null,
            422,
            'Tin tuyển dụng hoặc CV chưa có kỹ năng nên chưa thể tính Matching.'
        );

        $matching->storeBasic($job, $cv, $result);

        return response()->json($result);
    }

    /** Matching bằng AI (PB15b); AI lỗi thì dùng Matching cơ bản */
    public function ai(Request $request, MatchingService $matching)
    {
        [$job, $cv] = $this->resolvePair($request);

        // CV upload phải được phân tích trước; CV trực tuyến vốn đã có dữ liệu có cấu trúc.
        abort_if(
            $cv->is_uploaded && $cv->parse_status !== 'success',
            422,
            'CV này chưa được phân tích nên chưa thể chấm điểm bằng AI. Ứng viên cần dùng chức năng "Phân tích CV bằng AI" trước.'
        );

        try {
            return response()->json($matching->ai($job, $cv) + ['fallback' => false]);
        } catch (AiServiceException) {
            $basic = $matching->basic($job, $cv);

            abort_if(
                $basic === null,
                503,
                'Dịch vụ AI tạm thời không khả dụng và chưa đủ dữ liệu kỹ năng để tính Matching cơ bản. Vui lòng thử lại sau.'
            );

            $matching->storeBasic($job, $cv, $basic);

            return response()->json($basic + [
                'fallback' => true,
                'notice' => 'Dịch vụ AI tạm thời không khả dụng. Đang hiển thị Matching cơ bản theo kỹ năng.',
            ]);
        }
    }

    /**
     * Kiểm tra đầu vào và quyền: chỉ chủ tin, và CV phải thuộc đơn ứng tuyển vào tin đó (PB20).
     *
     * @return array{0: Job, 1: Cv}
     */
    private function resolvePair(Request $request): array
    {
        $data = $request->validate([
            'job_id' => ['required', 'integer', 'exists:jobs,id'],
            'cv_id' => ['required', 'integer', 'exists:cvs,id'],
        ], [
            'job_id.required' => 'Vui lòng chọn tin tuyển dụng.',
            'job_id.exists' => 'Tin tuyển dụng không tồn tại.',
            'cv_id.required' => 'Vui lòng nhập mã CV.',
            'cv_id.exists' => 'CV không tồn tại.',
        ]);

        $recruiter = $this->recruiter($request);
        $job = Job::with('skills:id,name')->findOrFail($data['job_id']);

        abort_if(
            (int) $job->company_id !== (int) $recruiter->company_id,
            403,
            'Bạn chỉ xem được Matching của tin tuyển dụng thuộc công ty mình.'
        );

        $cv = Cv::with(['skills:id,name', 'experiences', 'educations'])->findOrFail($data['cv_id']);

        abort_unless(
            Application::where('job_id', $job->id)->where('cv_id', $cv->id)->exists(),
            403,
            'Chỉ xem được Matching của CV thuộc đơn ứng tuyển vào tin tuyển dụng của bạn.'
        );

        return [$job, $cv];
    }
}
