<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Education extends Model
{
    protected $table = 'educations';

    protected $fillable = ['cv_id', 'school', 'major', 'degree', 'start_year', 'end_year'];
}
