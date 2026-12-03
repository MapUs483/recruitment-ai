<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\LogsAdminActions;
use App\Models\Job;
use App\Models\Recruiter;
use Illuminate\Http\Request;

class AdminRecruiterController extends Controller
{
    use LogsAdminActions;

    /** UC19 - Danh sách nhà tuyển dụng và công ty */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,locked'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $query = Recruiter::query()
            ->with(['user:id,name,email,status,created_at', 'company:id,name,address'])
            ->addSelect([
                'jobs_count' => Job::query()->selectRaw('COUNT(*)')->whereColumn('jobs.company_id', 'recruiters.company_id'),
            ]);

        if (! empty($filters['search'])) {
            $keyword = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(function ($q) use ($keyword) {
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', $keyword)->orWhere('email', 'like', $keyword))
                    ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $keyword));
            });
        }

        if (! empty($filters['status'])) {
            $query->whereHas('user', fn ($u) => $u->where('status', $filters['status']));
        }

        $page = $query->orderByDesc('recruiters.id')->paginate($filters['per_page'] ?? 15);
        $page->getCollection()->transform(fn (Recruiter $r) => $this->payload($r));

        return response()->json($page);
    }

    /** UC19 - Khóa / mở khóa tài khoản nhà tuyển dụng */
    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,locked'],
        ], [
            'status.required' => 'Vui lòng chọn trạng thái.',
            'status.in' => 'Trạng thái không hợp lệ.',
        ]);

        $recruiter = Recruiter::with(['user:id,name,email,status,created_at', 'company:id,name,address'])->findOrFail($id);
        $user = $recruiter->user;

        // Luồng thay thế UC19: đã ở trạng thái này thì hiển thị trạng thái hiện tại, không cập nhật lại.
        if ($user->status === $data['status']) {
            return response()->json([
                'message' => 'Tài khoản đã ở trạng thái này, không có gì thay đổi.',
                'recruiter' => $this->payload($recruiter),
            ]);
        }

        $user->status = $data['status'];
        $user->save();

        $this->logAdmin($request, $data['status'] === 'locked' ? 'recruiter.lock' : 'recruiter.unlock', 'recruiter', $recruiter->id, [
            'email' => $user->email,
        ]);

        return response()->json([
            'message' => $data['status'] === 'locked' ? 'Đã khóa nhà tuyển dụng.' : 'Đã mở khóa nhà tuyển dụng.',
            'recruiter' => $this->payload($recruiter),
        ]);
    }

    private function payload(Recruiter $recruiter): array
    {
        return [
            'id' => $recruiter->id,
            'name' => $recruiter->user->name,
            'email' => $recruiter->user->email,
            'status' => $recruiter->user->status,
            'company' => $recruiter->company
                ? ['id' => $recruiter->company->id, 'name' => $recruiter->company->name, 'address' => $recruiter->company->address]
                : null,
            'jobs_count' => (int) ($recruiter->jobs_count ?? 0),
            'created_at' => $recruiter->user->created_at,
        ];
    }
}
