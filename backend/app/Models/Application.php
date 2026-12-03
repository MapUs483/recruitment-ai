<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Application extends Model
{
    public const STATUS_LABELS = [
        'submitted' => 'Đã nộp',
        'reviewing' => 'Đang xem xét',
        'interview' => 'Phỏng vấn',
        'rejected' => 'Từ chối',
        'accepted' => 'Trúng tuyển',
    ];

    protected $fillable = ['job_id', 'candidate_id', 'cv_id', 'status', 'recruiter_note', 'applied_at'];

    protected $appends = ['status_label'];

    protected function casts(): array
    {
        return ['applied_at' => 'datetime'];
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }
}
