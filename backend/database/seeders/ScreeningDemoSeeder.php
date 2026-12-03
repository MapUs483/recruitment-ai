<?php
namespace Database\Seeders;

use App\Models\Application;
use App\Models\Candidate;
use App\Models\Job;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sinh 40 ứng viên demo (kèm CV đầy đủ) nộp vào tin "Lập trình viên Laravel"
 * để thử chức năng sàng lọc CV.
 *
 * Chạy:   php artisan db:seed --class=ScreeningDemoSeeder
 * Chạy lại không tạo trùng (nhận diện theo email ungvienNN@example.com).
 * Mật khẩu chung của các tài khoản: Password123
 *
 * Mỗi nhóm ứng viên có "nhãn mong đợi" (invite / maybe / reject), được ghi ra
 * storage/app/screening_demo_labels.csv để đối chiếu với kết quả AI.
 *
 * Xóa dữ liệu demo (cascade xóa luôn CV và đơn ứng tuyển):
 *   User::where('email', 'like', 'ungvien%@example.com')->delete();
 */
class ScreeningDemoSeeder extends Seeder
{
    private const JOB_TITLE = 'Lập trình viên Laravel';
    private const PASSWORD = 'Password123';
    private const EMAIL_PREFIX = 'ungvien';

    /** Nhóm => [số lượng, nhãn mong đợi, ghi chú] */
    private const GROUPS = [
        'strong' => [6, 'invite', 'Đủ 4 kỹ năng yêu cầu, kinh nghiệm Laravel dài'],
        'good' => [8, 'invite', 'Có PHP, Laravel, MySQL; thiếu Vue.js, kinh nghiệm vừa phải'],
        'borderline' => [8, 'maybe', 'Thiếu Laravel (làm WordPress) hoặc mới thực tập'],
        'frontend' => [6, 'reject', 'Frontend React/TypeScript, khác công nghệ backend'],
        'mismatch' => [6, 'reject', 'Lĩnh vực khác (dữ liệu, Java, thiết kế, kiểm thử)'],
        'stuffer' => [3, 'reject', 'Liệt kê rất nhiều kỹ năng nhưng không có kinh nghiệm'],
        'hidden_gem' => [3, 'invite', 'Chỉ tick PHP, MySQL nhưng mô tả kinh nghiệm Laravel và Vue rõ ràng'],
    ];

    private const HO = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ'];
    private const DEM = ['Minh', 'Quốc', 'Hữu', 'Thành', 'Anh', 'Ngọc', 'Gia', 'Hoài', 'Đức', 'Bảo'];
    private const TEN = [
        'An', 'Bình', 'Châu', 'Dũng', 'Giang', 'Hà', 'Hải', 'Hiếu', 'Khoa', 'Lan', 'Linh', 'Long',
        'Mai', 'Nam', 'Phúc', 'Quân', 'Sơn', 'Thảo', 'Trang', 'Tuấn', 'Vy', 'Yến', 'Nhi', 'Kiên',
    ];
    private const COMPANIES = [
        'Công ty Phần mềm Alpha', 'Công ty TNHH Giải pháp Beta', 'Công ty Công nghệ Gamma',
        'Công ty Cổ phần Delta Tech', 'Công ty TNHH Epsilon Soft', 'Công ty Phần mềm Zeta',
    ];
    private const SCHOOLS = [
        'Đại học Bách khoa Đà Nẵng', 'Đại học Công nghệ Thông tin', 'Đại học Khoa học Tự nhiên',
        'Đại học Duy Tân', 'Đại học FPT', 'Đại học Sư phạm Kỹ thuật',
    ];

    public function run(): void
    {
        $job = Job::where('title', self::JOB_TITLE)->first();

        if (! $job) {
            $this->command?->error('Không tìm thấy tin "'.self::JOB_TITLE.'". Hãy chạy JobSeeder trước.');

            return;
        }

        $skillIds = Skill::pluck('id', 'name'); // tên kỹ năng => id

        if ($skillIds->isEmpty()) {
            $this->command?->error('Danh mục kỹ năng đang trống. Hãy chạy SkillSeeder trước.');

            return;
        }

        $this->configureJob($job, $skillIds->all());

        $rows = [];
        $n = 0;

        DB::transaction(function () use ($job, $skillIds, &$rows, &$n) {
            foreach (self::GROUPS as $type => [$count, $expected, $note]) {
                for ($k = 0; $k < $count; $k++) {
                    $n++;
                    $profile = $this->profile($type, $k);
                    $email = sprintf('%s%02d@example.com', self::EMAIL_PREFIX, $n);
                    $name = $this->fullName($n);

                    $user = User::firstOrCreate(
                        ['email' => $email],
                        ['name' => $name, 'password' => self::PASSWORD, 'role' => 'candidate']
                    );

                    $candidate = $user->candidate ?? Candidate::create([
                        'user_id' => $user->id,
                        'phone' => '09'.(10000000 + $n * 7919),
                        'address' => $this->pick(['Đà Nẵng', 'Hồ Chí Minh', 'Hà Nội', 'Huế', 'Cần Thơ'], $n),
                    ]);

                    $cv = $candidate->cvs()->first();

                    // Chỉ dựng CV khi ứng viên chưa có (chạy lại seeder không nhân đôi).
                    if (! $cv) {
                        $cv = $candidate->cvs()->create([
                            'title' => $profile['title'],
                            'summary' => $profile['summary'],
                            'parse_status' => 'success', // dữ liệu có cấu trúc sẵn, không cần parse
                        ]);

                        foreach ($profile['experiences'] as $experience) {
                            $cv->experiences()->create($experience);
                        }

                        foreach ($profile['educations'] as $education) {
                            $cv->educations()->create($education);
                        }

                        $ids = collect($profile['skills'])
                            ->map(fn (string $skill) => $skillIds[$skill] ?? null)
                            ->filter()
                            ->values()
                            ->all();

                        $cv->skills()->sync($ids);
                    }

                    Application::firstOrCreate(
                        ['job_id' => $job->id, 'candidate_id' => $candidate->id],
                        [
                            'cv_id' => $cv->id,
                            'status' => 'submitted',
                            'applied_at' => now()->subDays($n % 14)->subHours($n),
                        ]
                    );

                    $rows[] = [$email, $name, $type, $expected, $note];
                }
            }
        });

        $path = $this->writeLabels($rows);

        $this->command?->info("Đã tạo/cập nhật {$n} ứng viên nộp vào tin \"{$job->title}\" (id {$job->id}).");
        $this->command?->info('Mật khẩu chung: '.self::PASSWORD.'. Email: '.self::EMAIL_PREFIX.'01@example.com đến '.sprintf('%s%02d', self::EMAIL_PREFIX, $n).'@example.com');
        $this->command?->info("Nhãn mong đợi: {$path}");
    }

    /** Đặt cấu hình sàng lọc cho tin demo: cần 3 người, ngưỡng 70, mời gấp đôi; PHP/Laravel là kỹ năng bắt buộc. */
    private function configureJob(Job $job, array $skillIds): void
    {
        $job->update(['openings' => 3, 'min_score' => 70, 'shortlist_ratio' => 2.0]);

        $importance = ['PHP' => 3, 'Laravel' => 3, 'MySQL' => 2, 'Vue.js' => 1];
        $payload = [];

        foreach ($importance as $name => $level) {
            if (isset($skillIds[$name])) {
                $payload[$skillIds[$name]] = ['importance' => $level];
            }
        }

        $job->skills()->syncWithoutDetaching($payload);
    }

    private function profile(string $type, int $k): array
    {
        $company = $this->pick(self::COMPANIES, $k);
        $company2 = $this->pick(self::COMPANIES, $k + 3);
        $school = $this->pick(self::SCHOOLS, $k);
        $endYear = 2014 + ($k % 8);

        $education = fn (string $major, string $degree = 'Đại học', ?int $end = null) => [[
            'school' => $school,
            'major' => $major,
            'degree' => $degree,
            'start_year' => ($end ?? $endYear) - ($degree === 'Cao đẳng' ? 3 : 4),
            'end_year' => $end ?? $endYear,
        ]];

        return match ($type) {
            'strong' => [
                'title' => 'Backend Developer (Laravel)',
                'summary' => 'Lập trình viên backend hơn '.(3 + $k % 3).' năm kinh nghiệm xây dựng API và hệ thống quản lý bằng Laravel, quen phối hợp với nhóm Frontend Vue.js.',
                'skills' => array_merge(
                    ['PHP', 'Laravel', 'MySQL', 'Vue.js'],
                    $this->extra(['Git', 'Docker', 'REST API', 'Testing', 'Linux', 'Tailwind CSS'], $k, 2)
                ),
                'experiences' => [
                    [
                        'company' => $company,
                        'position' => 'Lập trình viên Laravel',
                        'years' => 3.0 + ($k % 3),
                        'description' => 'Phát triển và bảo trì API bằng Laravel cho hệ thống quản lý bán hàng, thiết kế cơ sở dữ liệu MySQL và tối ưu truy vấn. Phối hợp với nhóm Frontend để tích hợp giao diện Vue.js.',
                    ],
                    [
                        'company' => $company2,
                        'position' => 'Lập trình viên PHP',
                        'years' => 1.5 + ($k % 2) * 0.5,
                        'description' => 'Xây dựng chức năng mới bằng PHP và Laravel, viết kiểm thử và tham gia review code.',
                    ],
                ],
                'educations' => $education('Công nghệ thông tin'),
            ],

            'good' => [
                'title' => 'Lập trình viên PHP/Laravel',
                'summary' => 'Có kinh nghiệm phát triển website và API bằng Laravel, mong muốn làm việc trong nhóm sản phẩm.',
                'skills' => array_merge(['PHP', 'Laravel', 'MySQL'], $this->extra(['Git', 'REST API', 'HTML', 'CSS'], $k, 1)),
                'experiences' => [[
                    'company' => $company,
                    'position' => 'Lập trình viên PHP',
                    'years' => 2.0 + ($k % 4) * 0.5,
                    'description' => 'Phát triển website và API bằng Laravel, làm việc với MySQL, triển khai tính năng theo yêu cầu khách hàng.',
                ]],
                'educations' => $education($k % 2 === 0 ? 'Công nghệ thông tin' : 'Hệ thống thông tin'),
            ],

            'borderline' => $k % 2 === 0
                ? [
                    'title' => 'Lập trình viên Web (PHP)',
                    'summary' => 'Làm website bằng PHP thuần và WordPress, đang tìm hiểu thêm về framework.',
                    'skills' => ['PHP', 'MySQL', 'JavaScript', 'HTML', 'CSS'],
                    'experiences' => [[
                        'company' => $company,
                        'position' => 'Lập trình viên Web',
                        'years' => 1.0 + ($k % 3) * 0.5,
                        'description' => 'Xây dựng và tùy biến website WordPress, viết plugin PHP đơn giản, quản trị cơ sở dữ liệu MySQL.',
                    ]],
                    'educations' => $education('Công nghệ thông tin', 'Cao đẳng'),
                ]
                : [
                    'title' => 'Thực tập sinh Backend (Laravel)',
                    'summary' => 'Sinh viên mới ra trường, đã thực tập 6 tháng với Laravel.',
                    'skills' => ['PHP', 'Laravel', 'Git'],
                    'experiences' => [[
                        'company' => $company,
                        'position' => 'Thực tập sinh Backend',
                        'years' => 0.5,
                        'description' => 'Thực tập 6 tháng, tham gia sửa lỗi và viết một số API nhỏ bằng Laravel dưới sự hướng dẫn của mentor.',
                    ]],
                    'educations' => $education('Công nghệ thông tin', 'Đại học', 2025),
                ],

            'frontend' => [
                'title' => 'Frontend Developer (React)',
                'summary' => 'Lập trình viên frontend tập trung vào React và TypeScript.',
                'skills' => array_merge(['JavaScript', 'TypeScript', 'React', 'HTML', 'CSS'], $this->extra(['Node.js', 'Git', 'Tailwind CSS'], $k, 1)),
                'experiences' => [[
                    'company' => $company,
                    'position' => 'Frontend Developer',
                    'years' => 2.0 + ($k % 3),
                    'description' => 'Xây dựng giao diện web bằng React và TypeScript, tích hợp REST API, tối ưu hiệu năng trang.',
                ]],
                'educations' => $education('Công nghệ thông tin'),
            ],

            'mismatch' => match ($k % 4) {
                0 => [
                    'title' => 'Kỹ sư dữ liệu',
                    'summary' => 'Quan tâm đến xử lý ngôn ngữ tự nhiên và học máy.',
                    'skills' => ['Python', 'Machine Learning', 'NLP', 'SQL'],
                    'experiences' => [[
                        'company' => $company,
                        'position' => 'Kỹ sư dữ liệu',
                        'years' => 2.5,
                        'description' => 'Xây dựng mô hình phân loại văn bản bằng Python, xử lý dữ liệu và huấn luyện mô hình.',
                    ]],
                    'educations' => $education('Khoa học dữ liệu'),
                ],
                1 => [
                    'title' => 'Lập trình viên Java',
                    'summary' => 'Phát triển dịch vụ backend trên nền tảng Java.',
                    'skills' => ['Java', 'C#', 'SQL', 'Git'],
                    'experiences' => [[
                        'company' => $company,
                        'position' => 'Lập trình viên Java',
                        'years' => 3.0,
                        'description' => 'Phát triển dịch vụ backend bằng Java Spring cho hệ thống nội bộ của ngân hàng.',
                    ]],
                    'educations' => $education('Kỹ thuật phần mềm'),
                ],
                2 => [
                    'title' => 'Thiết kế UI/UX',
                    'summary' => 'Thiết kế giao diện và trải nghiệm người dùng cho ứng dụng web và di động.',
                    'skills' => ['Figma', 'HTML', 'CSS'],
                    'experiences' => [[
                        'company' => $company,
                        'position' => 'Thiết kế UI/UX',
                        'years' => 2.0,
                        'description' => 'Thiết kế giao diện ứng dụng trên Figma, làm prototype và bàn giao cho lập trình viên.',
                    ]],
                    'educations' => $education('Thiết kế đồ họa'),
                ],
                default => [
                    'title' => 'Kiểm thử phần mềm',
                    'summary' => 'Kiểm thử thủ công và tự động, làm việc theo quy trình Scrum.',
                    'skills' => ['Testing', 'Scrum', 'Tiếng Anh'],
                    'experiences' => [[
                        'company' => $company,
                        'position' => 'Kiểm thử viên',
                        'years' => 2.0,
                        'description' => 'Viết test case, kiểm thử thủ công và báo cáo lỗi, làm việc theo quy trình Scrum.',
                    ]],
                    'educations' => $education('Công nghệ thông tin'),
                ],
            },

            'stuffer' => [
                'title' => 'Lập trình viên Fullstack',
                'summary' => 'Mong muốn học hỏi và phát triển bản thân trong môi trường chuyên nghiệp.',
                'skills' => [
                    'PHP', 'Laravel', 'MySQL', 'Vue.js', 'JavaScript', 'TypeScript', 'React', 'Node.js',
                    'Python', 'Docker', 'AWS', 'REST API', 'Git', 'Linux', 'Testing',
                ],
                'experiences' => [],
                'educations' => $education('Công nghệ thông tin', 'Cao đẳng', 2026),
            ],

            'hidden_gem' => [
                'title' => 'Backend Developer',
                'summary' => 'Nhiều năm làm việc với hệ thống PHP, hiện tập trung vào Laravel.',
                'skills' => ['PHP', 'MySQL', 'Git'], // cố ý không tick Laravel và Vue.js
                'experiences' => [
                    [
                        'company' => $company,
                        'position' => 'Backend Developer',
                        'years' => 4.0,
                        'description' => 'Thiết kế và phát triển RESTful API bằng framework Laravel 9, xây dựng giao diện quản trị bằng Vue 3, làm việc với cơ sở dữ liệu MySQL.',
                    ],
                    [
                        'company' => $company2,
                        'position' => 'Lập trình viên PHP',
                        'years' => 1.0,
                        'description' => 'Bảo trì hệ thống PHP cũ và nâng cấp dần sang Laravel.',
                    ],
                ],
                'educations' => $education('Công nghệ thông tin'),
            ],

            default => throw new \InvalidArgumentException("Nhóm ứng viên không hợp lệ: {$type}"),
        };
    }

    private function fullName(int $n): string
    {
        return $this->pick(self::HO, $n).' '.$this->pick(self::DEM, $n * 3).' '.$this->pick(self::TEN, $n * 7);
    }

    /** Lấy phần tử theo vòng, để dữ liệu thay đổi nhưng luôn giống nhau giữa các lần chạy. */
    private function pick(array $items, int $index): string
    {
        return $items[$index % count($items)];
    }

    /** Lấy $count phần tử liên tiếp (theo vòng) bắt đầu từ vị trí $offset. */
    private function extra(array $pool, int $offset, int $count): array
    {
        $out = [];

        for ($i = 0; $i < $count; $i++) {
            $out[] = $pool[($offset + $i) % count($pool)];
        }

        return array_values(array_unique($out));
    }

    /** Ghi nhãn mong đợi ra CSV (có BOM để Excel đọc đúng tiếng Việt). */
    private function writeLabels(array $rows): string
    {
        $path = storage_path('app/screening_demo_labels.csv');
        $handle = fopen($path, 'w');

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['email', 'name', 'archetype', 'expected', 'note'], ',', '"', '\\');

        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '\\');
        }

        fclose($handle);

        return $path;
    }
}
