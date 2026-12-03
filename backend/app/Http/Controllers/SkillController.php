<?php
namespace App\Http\Controllers;

use App\Models\Skill;

class SkillController extends Controller
{
    public function __invoke()
    {
        return response()->json(
            Skill::orderBy('name')->get(['id', 'name'])
        );
    }
}
