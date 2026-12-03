<?php
namespace Database\Seeders;

use App\Models\MatchingConfig;
use Illuminate\Database\Seeder;

class MatchingConfigSeeder extends Seeder
{
    public function run(): void
    {
        // Chỉ tạo khi chưa có cấu hình nào (không ghi đè trọng số đã tinh chỉnh).
        if (MatchingConfig::count() === 0) {
            MatchingConfig::create([
                'skill_weight' => 0.50,
                'experience_weight' => 0.30,
                'education_weight' => 0.20,
            ]);
        }
    }
}
