<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchingConfig extends Model
{
    protected $fillable = ['skill_weight', 'experience_weight', 'education_weight'];

    protected function casts(): array
    {
        return [
            'skill_weight' => 'float',
            'experience_weight' => 'float',
            'education_weight' => 'float',
        ];
    }
}
