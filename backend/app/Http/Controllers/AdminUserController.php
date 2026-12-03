<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\LogsAdminActions;
use App\Models\User;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    use LogsAdminActions;

    /** UC17 - Danh sách người dùng, tìm theo tên hoặc email */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:candidate,recruiter,admin'],
            'status' => ['nullable', 'in:active,locked'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $query = User::query()->select(['id', 'name', 'email', 'role', 'status', 'created_at']);

        if (! empty($filters['search'])) {
            $keyword = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $keyword)->orWhere('email', 'like', $keyword));
        }

        if (! empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return response()->json($query->orderByDesc('id')->paginate($filters['per_page'] ?? 15));
    }

    /** UC17 - Khóa / mở khóa tài khoản */
    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,locked'],
        ], [
            'status.required' => 'Vui lòng chọn trạng thái.',
            'status.in' => 'Trạng thái không hợp lệ.',
        ]);

        $user = User::findOrFail($id);

        // Tránh tự khóa mình hoặc khóa mất quyền quản trị của hệ thống.
        abort_if($user->role === 'admin', 422, 'Không thể thay đổi trạng thái của tài khoản quản trị viên.');

        if ($user->status === $data['status']) {
            return response()->json([
                'message' => 'Tài khoản đã ở trạng thái này, không có gì thay đổi.',
                'user' => $this->payload($user),
            ]);
        }

        $user->status = $data['status'];
        $user->save();

        $this->logAdmin($request, $data['status'] === 'locked' ? 'user.lock' : 'user.unlock', 'user', $user->id, [
            'email' => $user->email,
        ]);

        return response()->json([
            'message' => $data['status'] === 'locked' ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.',
            'user' => $this->payload($user),
        ]);
    }

    private function payload(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'role', 'status']);
    }
}
