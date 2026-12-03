<?php
namespace App\Http\Controllers\Concerns;

use App\Models\Recruiter;
use Illuminate\Http\Request;

trait ResolvesRecruiter
{
    /** Lấy hồ sơ nhà tuyển dụng của người đăng nhập; chưa có hồ sơ → 403 */
    protected function recruiter(Request $request): Recruiter
    {
        $recruiter = $request->user()->recruiter;

        abort_if(! $recruiter, 403, 'Tài khoản nhà tuyển dụng chưa được thiết lập hồ sơ.');

        return $recruiter;
    }
}
