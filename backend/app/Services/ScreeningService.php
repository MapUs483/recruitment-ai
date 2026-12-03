<?php
namespace App\Services;

use App\Models\Application;
use App\Models\Cv;
use App\Models\Job;
use App\Models\MatchingResult;

class ScreeningService
{
    private const PRESERVED_STAGES = ['reviewed', 'interview', 'rejected'];

    private const ACTIVE_PASSING_STAGES = ['scored', 'shortlisted', 'reserve', 'reviewed', 'interview'];

    public function __construct(private readonly MatchingService $matching)
    {
    }

    /**
     * Run a low-cost skill pre-screen, then AI scoring for candidates who pass it.
     *
     * @return array{processed: int, eligible: int, target: int, shortfall: int}
     */
    public function run(Job $job, bool $includeReviewing = false): array
    {
        $job->loadMissing('skills:id,name');
        $statuses = $includeReviewing ? ['submitted', 'reviewing'] : ['submitted'];
        $applications = Application::query()
            ->where('job_id', $job->id)
            ->whereIn('status', $statuses)
            ->with(['cv.skills:id,name', 'cv.experiences', 'cv.educations'])
            ->get();

        $existingResults = MatchingResult::query()
            ->where('job_id', $job->id)
            ->whereIn('cv_id', $applications->pluck('cv_id'))
            ->get()
            ->keyBy('cv_id');

        $configUpdatedAt = $this->matching->latestConfigUpdatedAt();
        $processed = 0;
        $requiredSkills = $job->skills->filter(fn ($skill) => (bool) $skill->pivot->required);

        foreach ($applications as $application) {
            $cv = $application->cv;
            $existing = $existingResults->get($cv->id);

            if ($existing && in_array($existing->stage, self::PRESERVED_STAGES, true)) {
                continue;
            }

            $processed++;
            $basic = $this->matching->basic($job, $cv);
            $overlap = $this->matching->skillOverlap($job, $cv);
            $cvSkillIds = $cv->skills->pluck('id');
            $missingRequired = $requiredSkills
                ->filter(fn ($skill) => ! $cvSkillIds->contains($skill->id))
                ->pluck('name')
                ->values()
                ->all();

            if ($missingRequired) {
                $this->saveScreeningResult($job, $cv, [
                    'stage' => 'mandatory_failed',
                    'score' => $basic['score'] ?? 0,
                    'method' => $basic['method'] ?? 'basic',
                    'matched_skills' => $overlap['matched'],
                    'missing_skills' => $overlap['missing'],
                    'eligibility_reason' => 'Thiếu kỹ năng bắt buộc: '.implode(', ', $missingRequired),
                ]);

                continue;
            }

            // basic() avoids an AI call for clear low-skill matches; AI decides the final threshold.
            if ($basic !== null && $basic['score'] < $job->min_score) {
                $this->saveScreeningResult($job, $cv, [
                    'stage' => 'below_threshold',
                    'score' => $basic['score'],
                    'method' => 'basic',
                    'matched_skills' => $basic['matched_skills'],
                    'missing_skills' => $basic['missing_skills'],
                    'eligibility_reason' => 'Điểm sàng lọc kỹ năng cơ bản thấp hơn ngưỡng '.$job->min_score.'.',
                ]);

                continue;
            }

            $result = $this->matching->freshAiResult($job, $cv, $configUpdatedAt, $existing)
                ?? $this->matching->ai($job, $cv);
            $stage = $result['score'] >= $job->min_score ? 'scored' : 'below_threshold';

            $this->saveScreeningResult($job, $cv, [
                'stage' => $stage,
                'score' => $result['score'],
                'method' => 'ai',
                'skill_score' => $result['skill_score'],
                'experience_score' => $result['experience_score'],
                'education_score' => $result['education_score'],
                'matched_skills' => $result['matched_skills'],
                'missing_skills' => $result['missing_skills'],
                'matched_criteria' => $result['matched_criteria'],
                'missing_criteria' => $result['missing_criteria'],
                'explanation' => $result['explanation'],
                'confidence' => $result['confidence'],
                'eligibility_reason' => $stage === 'below_threshold'
                    ? 'Điểm AI thấp hơn ngưỡng '.$job->min_score.'.'
                    : null,
            ]);
        }

        $eligible = $this->rankAndShortlist($job);
        $target = $job->openings * $job->shortlist_ratio;

        return [
            'processed' => $processed,
            'eligible' => $eligible,
            'target' => $target,
            'shortfall' => max(0, $target - $eligible),
        ];
    }

    private function rankAndShortlist(Job $job): int
    {
        $target = $job->openings * $job->shortlist_ratio;

        $activeResults = MatchingResult::query()
            ->where('job_id', $job->id)
            ->whereIn('stage', self::ACTIVE_PASSING_STAGES)
            ->whereExists(function ($query) use ($job) {
                $query->selectRaw('1')
                    ->from('applications')
                    ->where('applications.job_id', $job->id)
                    ->whereColumn('applications.cv_id', 'matching_results.cv_id');
            })
            ->orderByDesc('score')
            ->orderBy('id')
            ->get();

        if ($activeResults->isEmpty()) {
            return 0;
        }

        $occupiedSlots = $activeResults
            ->whereIn('stage', ['reviewed', 'interview'])
            ->count();
        $remainingSlots = max(0, $target - $occupiedSlots);

        $rank = 0;
        $previousScore = null;
        $mutableIndex = 0;
        $mutableRank = 0;
        $previousMutableScore = null;

        foreach ($activeResults as $index => $candidate) {
            $score = round((float) $candidate->score, 2);

            if ($previousScore === null || abs($score - $previousScore) >= 0.001) {
                $rank = $index + 1;
            }
            $previousScore = $score;

            // Preserve recruiter decisions made during review/interview without altering their stage or rank.
            if (in_array($candidate->stage, ['reviewed', 'interview'], true)) {
                continue;
            }

            if ($previousMutableScore === null || abs($score - $previousMutableScore) >= 0.001) {
                $mutableRank = $mutableIndex + 1;
            }
            $previousMutableScore = $score;
            $mutableIndex++;

            $isShortlisted = $remainingSlots > 0 && $mutableRank <= $remainingSlots;

            MatchingResult::where('id', $candidate->id)->update([
                'stage' => $isShortlisted ? 'shortlisted' : 'reserve',
                'rank' => $rank,
                'eligibility_reason' => $isShortlisted
                    ? null
                    : 'Danh sách dự bị sau vị trí tuyển; hồ sơ hòa điểm được giữ cùng hạng.',
            ]);
        }

        return $activeResults->count();
    }

    private function saveScreeningResult(Job $job, Cv $cv, array $data): void
    {
        MatchingResult::updateOrCreate(
            ['job_id' => $job->id, 'cv_id' => $cv->id],
            array_merge([
                'method' => 'basic',
                'score' => 0,
                'skill_score' => null,
                'experience_score' => null,
                'education_score' => null,
                'matched_skills' => [],
                'missing_skills' => [],
                'matched_criteria' => null,
                'missing_criteria' => null,
                'explanation' => null,
                'confidence' => null,
                'rank' => null,
            ], $data)
        );
    }
}
