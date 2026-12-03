<?php
namespace Database\Seeders;

use App\Models\Company;
use App\Models\Recruiter;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Tài khoản demo - đổi mật khẩu khi triển khai thật.
        User::firstOrCreate(
            ['email' => 'admin@example.com'],
            ['name' => 'Quản trị viên', 'password' => 'Password123', 'role' => 'admin']
        );

        $recruiters = [
            [
                'email' => 'recruiter@example.com',
                'name' => 'Nhà tuyển dụng Demo',
                'company' => 'Công ty Demo A',
                'address' => 'Đà Nẵng',
            ],
            [
                'email' => 'recruiter2@example.com',
                'name' => 'Nhà tuyển dụng Demo 2',
                'company' => 'Công ty Demo B',
                'address' => 'Hà Nội',
            ],
        ];

        foreach ($recruiters as $item) {
            $user = User::firstOrCreate(
                ['email' => $item['email']],
                ['name' => $item['name'], 'password' => 'Password123', 'role' => 'recruiter']
            );

            // Chạy lại seeder không tạo trùng: chỉ tạo hồ sơ nhà tuyển dụng nếu chưa có.
            if (! $user->recruiter) {
                $company = Company::create([
                    'name' => $item['company'],
                    'address' => $item['address'],
                    'description' => 'Công ty dùng cho dữ liệu demo.',
                ]);

                Recruiter::create([
                    'user_id' => $user->id,
                    'company_id' => $company->id,
                ]);
            }
        }
    }
}
