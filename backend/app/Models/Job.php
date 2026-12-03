<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Job extends Model
{
    // is_hidden không mass-assignable: chỉ Admin đặt qua AdminJobController.
    protected $fillable = [
        'company_id', 'title', 'description', 'location', 'salary', 'status',
        'openings', 'min_score', 'shortlist_ratio',
    ];

    protected function casts(): array
    {
        return [
            'is_hidden' => 'boolean',
            'openings' => 'integer',
            'min_score' => 'float',
            'shortlist_ratio' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'job_skills')->withPivot('importance', 'required');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
