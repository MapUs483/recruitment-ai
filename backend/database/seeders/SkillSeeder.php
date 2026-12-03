<?php
namespace Database\Seeders;

use App\Models\Skill;
use Illuminate\Database\Seeder;

class SkillSeeder extends Seeder
{
    public function run(): void
    {
        $skills = [
            'PHP', 'Laravel', 'JavaScript', 'TypeScript', 'Vue.js', 'React', 'Node.js',
            'HTML', 'CSS', 'Tailwind CSS', 'Python', 'Java', 'C#', 'SQL', 'MySQL',
            'PostgreSQL', 'MongoDB', 'REST API', 'Git', 'Docker', 'Linux', 'AWS',
            'Machine Learning', 'NLP', 'Scrum', 'Testing', 'Figma', 'Tiếng Anh',
        ];

        foreach ($skills as $name) {
            Skill::firstOrCreate(['name' => $name]);
        }
    }
}
