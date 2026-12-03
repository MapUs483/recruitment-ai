<?php
namespace Database\Seeders;

use App\Models\Company;
use App\Models\Job;
use App\Models\Skill;
use Illuminate\Database\Seeder;

class JobSeeder extends Seeder
{
    public function run(): void
    {
        $jobs = [
            [
                'company' => 'Công ty Demo A',
                'title' => 'Lập trình viên Laravel',
                'location' => 'Đà Nẵng',
                'salary' => '15 - 25 triệu',
                'description' => 'Phát triển và bảo trì API cho hệ thống quản lý bằng Laravel, phối hợp với nhóm Frontend Vue.js.',
                'skills' => ['PHP', 'Laravel', 'MySQL', 'Vue.js'],
            ],
            [
                'company' => 'Công ty Demo A',
                'title' => 'Frontend Developer (Vue.js)',
                'location' => 'Hồ Chí Minh',
                'salary' => '12 - 20 triệu',
                'description' => 'Xây dựng giao diện web bằng Vue.js, làm việc với REST API.',
                'skills' => ['JavaScript', 'Vue.js', 'HTML', 'CSS'],
            ],
            [
                'company' => 'Công ty Demo B',
                'title' => 'Kỹ sư AI / NLP',
                'location' => 'Hà Nội',
                'salary' => '20 - 35 triệu',
                'description' => 'Xây dựng dịch vụ xử lý ngôn ngữ tự nhiên bằng Python.',
                'skills' => ['Python', 'Machine Learning', 'NLP'],
            ],
        ];

        foreach ($jobs as $item) {
            $company = Company::where('name', $item['company'])->first();

            if (! $company) {
                continue; // cần chạy UserSeeder trước
            }

            $job = Job::firstOrCreate(
                ['company_id' => $company->id, 'title' => $item['title']],
                [
                    'description' => $item['description'],
                    'location' => $item['location'],
                    'salary' => $item['salary'],
                    'status' => 'open',
                ]
            );

            $payload = Skill::whereIn('name', $item['skills'])
                ->pluck('id')
                ->mapWithKeys(fn ($id) => [$id => ['importance' => 2]])
                ->all();

            $job->skills()->syncWithoutDetaching($payload);
        }
    }
}
