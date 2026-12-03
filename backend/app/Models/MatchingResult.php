<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchingResult extends Model
{
    protected $fillable = [
        'job_id', 'cv_id', 'method', 'score',
        'skill_score', 'experience_score', 'education_score',
        'matched_skills', 'missing_skills', 'matched_criteria', 'missing_criteria', 'explanation',
        'stage', 'rank', 'confidence', 'eligibility_reason',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'rank' => 'integer',
            'confidence' => 'float',
            'skill_score' => 'float',
            'experience_score' => 'float',
            'education_score' => 'float',
            'matched_skills' => 'array',
            'missing_skills' => 'array',
            'matched_criteria' => 'array',
            'missing_criteria' => 'array',
        ];
    }
}
