<?php
namespace App\Services;

use App\Exceptions\AiServiceException;
use App\Models\Cv;
use App\Models\Job;
use App\Models\MatchingConfig;
use App\Models\MatchingResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** UC16: Matching cơ bản (theo kỹ năng) và Matching bằng AI (điểm từng tiêu chí + trọng số). */
class MatchingService
{
    private const DEFAULT_WEIGHTS = ['skill' => 0.5, 'experience' => 0.3, 'education' => 0.2];

    /** Trọng số từ matching_configs (bản ghi mới nhất), chuẩn hóa để tổng bằng 1. */
    public function weights(): array
    {
        $config = MatchingConfig::latest('id')->first();

        $weights = [
            'skill' => (float) ($config?->skill_weight ?? self::DEFAULT_WEIGHTS['skill']),
            'experience' => (float) ($config?->experience_weight ?? self::DEFAULT_WEIGHTS['experience']),
            'education' => (float) ($config?->education_weight ?? self::DEFAULT_WEIGHTS['education']),
        ];

        $sum = array_sum($weights);

        if ($sum <= 0 || min($weights) < 0) {
            return self::DEFAULT_WEIGHTS;
        }

        return array_map(fn (float $w) => round($w / $sum, 4), $weights);
    }

    /** @return array{matched: array<int, string>, missing: array<int, string>, total: int} */
    public function skillOverlap(Job $job, Cv $cv): array
    {
        $cvSkillIds = $cv->skills->pluck('id');

        [$matched, $missing] = $job->skills->partition(
            fn ($skill) => $cvSkillIds->contains($skill->id)
        );

        return [
            'matched' => $matched->pluck('name')->values()->all(),
            'missing' => $missing->pluck('name')->values()->all(),
            'total' => $job->skills->count(),
        ];
    }

    /** Matching cơ bản: số kỹ năng khớp / tổng kỹ năng yêu cầu × 100. Null nếu thiếu dữ liệu. */
    public function basic(Job $job, Cv $cv): ?array
    {
        $overlap = $this->skillOverlap($job, $cv);

        if ($overlap['total'] === 0 || $cv->skills->isEmpty()) {
            return null;
        }

        return [
            'method' => 'basic',
            'job_id' => $job->id,
            'job_title' => $job->title,
            'cv_id' => $cv->id,
            'score' => round(count($overlap['matched']) / $overlap['total'] * 100, 2),
            'total_required' => $overlap['total'],
            'matched_count' => count($overlap['matched']),
            'matched_skills' => $overlap['matched'],
            'missing_skills' => $overlap['missing'],
        ];
    }

    /** Lưu kết quả cơ bản, nhưng không ghi đè kết quả AI đã có. */
    public function storeBasic(Job $job, Cv $cv, array $result): void
    {
        $existing = MatchingResult::where('job_id', $job->id)->where('cv_id', $cv->id)->first();

        if ($existing && $existing->method === 'ai') {
            return;
        }

        MatchingResult::updateOrCreate(
            ['job_id' => $job->id, 'cv_id' => $cv->id],
            [
                'method' => 'basic',
                'score' => $result['score'],
                'skill_score' => null,
                'experience_score' => null,
                'education_score' => null,
                'matched_skills' => $result['matched_skills'],
                'missing_skills' => $result['missing_skills'],
                'matched_criteria' => null,
                'missing_criteria' => null,
                'explanation' => null,
                'confidence' => null,
                'stage' => 'unprocessed',
                'rank' => null,
                'eligibility_reason' => null,
            ]
        );
    }

    /**
     * Chấm điểm bằng AI (chỉ gọi AI và tính tổng điểm theo trọng số, không ghi vào DB).
     *
     * @throws AiServiceException
     */
    public function evaluateAi(Job $job, Cv $cv): array
    {
        set_time_limit(120); // PHP-FPM mặc định 30 giây

        $scores = $this->callAi($job, $cv);
        $weights = $this->weights();

        $total = round(min(100, max(0,
            $weights['skill'] * $scores['skill_score']
            + $weights['experience'] * $scores['experience_score']
            + $weights['education'] * $scores['education_score']
        )), 2);

        $overlap = $this->skillOverlap($job, $cv);

        return [
            'method' => 'ai',
            'job_id' => $job->id,
            'job_title' => $job->title,
            'cv_id' => $cv->id,
            'score' => $total,
            'skill_score' => $scores['skill_score'],
            'experience_score' => $scores['experience_score'],
            'education_score' => $scores['education_score'],
            'weights' => $weights,
            'total_required' => $overlap['total'],
            'matched_count' => count($overlap['matched']),
            'matched_skills' => $overlap['matched'],
            'missing_skills' => $overlap['missing'],
            'matched_criteria' => $scores['matched_criteria'],
            'missing_criteria' => $scores['missing_criteria'],
            'explanation' => $scores['explanation'],
            'confidence' => $scores['confidence'],
        ];
    }

    /**
     * Matching bằng AI: AI chấm từng tiêu chí, Laravel tính điểm tổng theo trọng số rồi lưu.
     *
     * @throws AiServiceException
     */
    public function ai(Job $job, Cv $cv): array
    {
        $result = $this->evaluateAi($job, $cv);

        MatchingResult::updateOrCreate(
            ['job_id' => $job->id, 'cv_id' => $cv->id],
            [
                'method' => 'ai',
                'score' => $result['score'],
                'skill_score' => $result['skill_score'],
                'experience_score' => $result['experience_score'],
                'education_score' => $result['education_score'],
                'matched_skills' => $result['matched_skills'],
                'missing_skills' => $result['missing_skills'],
                'matched_criteria' => $result['matched_criteria'],
                'missing_criteria' => $result['missing_criteria'],
                'explanation' => $result['explanation'],
                'confidence' => $result['confidence'],
                'stage' => 'unprocessed',
                'rank' => null,
                'eligibility_reason' => null,
            ]
        );

        return $result;
    }

    public function latestConfigUpdatedAt(): ?Carbon
    {
        $updatedAt = MatchingConfig::latest('id')->value('updated_at');

        return $updatedAt ? Carbon::parse($updatedAt) : null;
    }

    /** Trả về kết quả AI đã lưu nếu còn mới (chưa có cập nhật ở tin, CV hoặc trọng số). */
    public function freshAiResult(Job $job, Cv $cv, ?Carbon $configUpdatedAt = null, ?MatchingResult $existing = null): ?array
    {
        if (func_num_args() < 3) {
            $configUpdatedAt = $this->latestConfigUpdatedAt();
        }

        $existing ??= MatchingResult::where('job_id', $job->id)
            ->where('cv_id', $cv->id)
            ->first();

        if (! $existing || $existing->method !== 'ai' || ! $existing->updated_at) {
            return null;
        }

        if ($job->updated_at && $existing->updated_at->lt($job->updated_at)) {
            return null;
        }

        if ($cv->updated_at && $existing->updated_at->lt($cv->updated_at)) {
            return null;
        }

        if ($configUpdatedAt && $existing->updated_at->lt($configUpdatedAt)) {
            return null;
        }

        $overlap = $this->skillOverlap($job, $cv);

        return [
            'method' => 'ai',
            'job_id' => $job->id,
            'job_title' => $job->title,
            'cv_id' => $cv->id,
            'score' => (float) $existing->score,
            'skill_score' => $existing->skill_score,
            'experience_score' => $existing->experience_score,
            'education_score' => $existing->education_score,
            'matched_skills' => $existing->matched_skills ?? $overlap['matched'],
            'missing_skills' => $existing->missing_skills ?? $overlap['missing'],
            'matched_criteria' => $existing->matched_criteria ?? [],
            'missing_criteria' => $existing->missing_criteria ?? [],
            'explanation' => $existing->explanation,
            'confidence' => $existing->confidence,
        ];
    }

    /** @throws AiServiceException */
    private function callAi(Job $job, Cv $cv): array
    {
        // Không gửi tên, email, số điện thoại: AI chỉ nhận dữ liệu cần để chấm điểm.
        $payload = [
            'job' => [
                'title' => $job->title,
                'description' => mb_substr($job->description, 0, 6000),
                'skills' => $job->skills->map(fn ($s) => [
                    'name' => $s->name,
                    'importance' => (int) ($s->pivot->importance ?? 2),
                    'required' => (bool) ($s->pivot->required ?? false),
                ])->values()->all(),
            ],
            'cv' => [
                'summary' => $cv->summary ? mb_substr($cv->summary, 0, 2000) : null,
                'skills' => $cv->skills->pluck('name')->values()->all(),
                'experiences' => $cv->experiences->take(15)->map(fn ($e) => [
                    'company' => $e->company,
                    'position' => $e->position,
                    'years' => (float) $e->years,
                    'description' => $e->description ? mb_substr($e->description, 0, 1500) : null,
                ])->values()->all(),
                'educations' => $cv->educations->take(10)->map(fn ($e) => [
                    'school' => $e->school,
                    'major' => $e->major,
                    'degree' => $e->degree,
                    'start_year' => $e->start_year,
                    'end_year' => $e->end_year,
                ])->values()->all(),
            ],
        ];

        $request = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout((int) config('services.ai.timeout', 60));

        if ($token = config('services.ai.token')) {
            $request = $request->withHeaders(['X-Internal-Token' => $token]);
        }

        try {
            $response = $request->post(rtrim(config('services.ai.url'), '/').'/match', $payload);
        } catch (ConnectionException $e) {
            throw new AiServiceException('Không kết nối được AI Service.', $e);
        }

        if ($response->failed()) {
            Log::warning('AI match request failed', ['status' => $response->status()]);

            throw new AiServiceException('AI Service trả về lỗi.');
        }

        $json = $response->json();

        $validator = Validator::make(is_array($json) ? $json : [], [
            'skill_score' => ['required', 'numeric', 'between:0,100'],
            'experience_score' => ['required', 'numeric', 'between:0,100'],
            'education_score' => ['required', 'numeric', 'between:0,100'],
            'matched_criteria' => ['present', 'array'],
            'matched_criteria.*.criterion' => ['required', 'string', 'max:300'],
            'matched_criteria.*.evidence' => ['required', 'string', 'max:1000'],
            'missing_criteria' => ['present', 'array'],
            'missing_criteria.*' => ['string', 'max:300'],
            'explanation' => ['required', 'string'],
            'confidence' => ['required', 'numeric', 'between:0,100'],
        ]);

        if ($validator->fails()) {
            throw new AiServiceException('AI Service trả về dữ liệu không hợp lệ.');
        }

        $list = fn ($value) => collect($value)
            ->filter(fn ($item) => is_string($item))
            ->map(fn ($item) => mb_substr(trim($item), 0, 300))
            ->filter()
            ->unique()
            ->take(15)
            ->values()
            ->all();

        $matchedCriteria = collect($json['matched_criteria'])
            ->filter(fn ($item) => is_array($item) && is_string($item['criterion'] ?? null) && is_string($item['evidence'] ?? null))
            ->map(fn ($item) => [
                'criterion' => mb_substr(trim($item['criterion']), 0, 300),
                'evidence' => mb_substr(trim($item['evidence']), 0, 1000),
            ])
            ->filter(fn ($item) => $item['criterion'] !== '' && $item['evidence'] !== '')
            ->unique('criterion')
            ->take(15)
            ->values()
            ->all();

        return [
            'skill_score' => round((float) $json['skill_score'], 2),
            'experience_score' => round((float) $json['experience_score'], 2),
            'education_score' => round((float) $json['education_score'], 2),
            'matched_criteria' => $matchedCriteria,
            'missing_criteria' => $list($json['missing_criteria']),
            'explanation' => mb_substr(trim($json['explanation']), 0, 2000),
            'confidence' => round((float) $json['confidence'], 2),
        ];
    }
}
