<?php
namespace App\Console\Commands;

use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Cho các ứng viên đã có sẵn (kèm CV) nộp đơn vào một tin tuyển dụng để thử sàng lọc.
 *
 * Ví dụ: php artisan demo:apply 4
 *        php artisan demo:apply 4 --all   (mọi tài khoản ứng viên, không lọc theo email)
 *
 * Không tạo user mới. Ứng viên đã nộp tin này rồi thì bỏ qua (chạy lại không bị trùng).
 */
class ApplyDemoCandidates extends Command
{
    protected $signature = 'demo:apply
        {job : ID của tin tuyển dụng}
        {--prefix=ungvien : Tiền tố email của ứng viên demo}
        {--all : Dùng mọi tài khoản ứng viên thay vì lọc theo tiền tố email}';

    protected $description = 'Cho các ứng viên demo (đã có CV) ứng tuyển vào một tin để thử chức năng sàng lọc';

    public function handle(): int
    {
        $job = Job::find($this->argument('job'));

        if (! $job) {
            $this->error('Không tìm thấy tin có id '.$this->argument('job').'.');
            $this->line('Xem danh sách tin bằng câu SQL: SELECT id, title, company_id FROM jobs;');

            return self::FAILURE;
        }

        $users = User::where('role', 'candidate')
            ->when(! $this->option('all'), fn ($query) => $query->where('email', 'like', $this->option('prefix').'%'))
            ->with('candidate.cvs')
            ->orderBy('id')
            ->get();

        if ($users->isEmpty()) {
            $this->error('Không có tài khoản ứng viên nào khớp.');
            $this->line('Thử thêm --all để lấy mọi tài khoản ứng viên, hoặc đổi --prefix cho đúng email.');

            return self::FAILURE;
        }

        $created = $existing = $noProfile = $noCv = 0;

        foreach ($users as $user) {
            $candidate = $user->candidate;

            if (! $candidate) {
                $noProfile++;
                continue;
            }

            $cv = $candidate->cvs->sortByDesc('id')->first(); // dùng CV mới nhất

            if (! $cv) {
                $noCv++;
                continue;
            }

            $application = Application::firstOrCreate(
                ['job_id' => $job->id, 'candidate_id' => $candidate->id],
                ['cv_id' => $cv->id, 'status' => 'submitted', 'applied_at' => now()->subHours($user->id % 72)]
            );

            $application->wasRecentlyCreated ? $created++ : $existing++;
        }

        $this->info("Tin: [{$job->id}] {$job->title}");
        $this->table(['Kết quả', 'Số lượng'], [
            ['Tài khoản ứng viên tìm thấy', $users->count()],
            ['Đơn mới tạo', $created],
            ['Đã nộp từ trước (bỏ qua)', $existing],
            ['Thiếu hồ sơ ứng viên (candidates)', $noProfile],
            ['Chưa có CV', $noCv],
        ]);

        if ($noProfile + $noCv > 0) {
            $this->warn('Có tài khoản thiếu hồ sơ hoặc CV nên chưa nộp được. Chạy ScreeningDemoSeeder để tạo đủ CV cho họ.');
        }

        return self::SUCCESS;
    }
}
