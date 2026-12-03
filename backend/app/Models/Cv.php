<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cv extends Model
{
    protected $fillable = ['candidate_id', 'title', 'summary', 'file_path', 'image_path', 'raw_text', 'parse_status'];

    // Không lộ đường dẫn nội bộ; raw_text dài nên chỉ bật khi thật sự cần (makeVisible).
    protected $hidden = ['file_path', 'image_path', 'raw_text'];

    protected $appends = ['is_uploaded', 'has_image', 'uploaded_file_is_image'];

    public function getIsUploadedAttribute(): bool
    {
        return ! empty($this->attributes['file_path']);
    }

    public function getHasImageAttribute(): bool
    {
        return ! empty($this->attributes['image_path']);
    }

    public function getUploadedFileIsImageAttribute(): bool
    {
        $path = $this->attributes['file_path'] ?? null;
        if (! $path) {
            return false;
        }

        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(Experience::class);
    }

    public function educations(): HasMany
    {
        return $this->hasMany(Education::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'cv_skills');
    }
}
