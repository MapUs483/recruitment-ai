<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesRecruiter;
use App\Http\Requests\UpdateCompanyRequest;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CompanyController extends Controller
{
    use ResolvesRecruiter;

    /** Xem thông tin công ty của tôi (null nếu chưa có) */
    public function show(Request $request)
    {
        $recruiter = $this->recruiter($request);

        return response()->json(['company' => $recruiter->company]);
    }

    /** Cập nhật công ty; nếu chưa có thì tạo mới và gắn vào nhà tuyển dụng */
    public function update(UpdateCompanyRequest $request)
    {
        $recruiter = $this->recruiter($request);
        $data = $request->validated();

        $company = DB::transaction(function () use ($recruiter, $data) {
            if ($recruiter->company) {
                $recruiter->company->update($data);

                return $recruiter->company;
            }

            $company = Company::create($data);
            $recruiter->update(['company_id' => $company->id]);

            return $company;
        });

        return response()->json([
            'message' => 'Cập nhật thông tin công ty thành công.',
            'company' => $company->fresh(),
        ]);
    }
}
