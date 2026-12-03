<?php
namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminStatsController extends Controller
{
    private const DAYS = 30;

    /** UC20 - Số liệu tổng quan và chuỗi theo thời gian (số bản ghi mới mỗi ngày) */
    public function __invoke()
    {
        $roles = User::query()->selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role');
        $statuses = Application::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $byStatus = [];
        foreach (array_keys(Application::STATUS_LABELS) as $status) {
            $byStatus[$status] = (int) ($statuses[$status] ?? 0);
        }

        return response()->json([
            'users' => [
                'total' => User::count(),
                'candidates' => (int) ($roles['candidate'] ?? 0),
                'recruiters' => (int) ($roles['recruiter'] ?? 0),
                'admins' => (int) ($roles['admin'] ?? 0),
                'locked' => User::where('status', 'locked')->count(),
            ],
            'jobs' => [
                'total' => Job::count(),
                'open' => Job::where('status', 'open')->count(),
                'closed' => Job::where('status', 'closed')->count(),
                'hidden' => Job::where('is_hidden', true)->count(),
            ],
            'applications' => [
                'total' => Application::count(),
                'by_status' => $byStatus,
            ],
            'series' => [
                'days' => self::DAYS,
                'users' => $this->series('users'),
                'jobs' => $this->series('jobs'),
                'applications' => $this->series('applications'),
            ],
        ]);
    }

    /** Số bản ghi mới mỗi ngày trong DAYS ngày gần nhất; ngày không có dữ liệu = 0. */
    private function series(string $table): array
    {
        $start = now()->subDays(self::DAYS - 1)->startOfDay();

        $rows = DB::table($table)
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $series = [];

        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $start->copy()->addDays($i)->toDateString();
            $series[] = ['date' => $day, 'count' => (int) ($rows[$day] ?? 0)];
        }

        return $series;
    }
}
