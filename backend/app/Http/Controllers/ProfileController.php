<?php
namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return response()->json($this->payload($request));
    }

    public function update(UpdateProfileRequest $request)
    {
        $data = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($user, $data) {
            $user->update(['name' => $data['name']]);

            if ($user->role === 'candidate') {
                $user->candidate()->update([
                    'phone' => $data['phone'] ?? null,
                    'address' => $data['address'] ?? null,
                ]);
            }
        });

        return response()->json([
            'message' => 'Cập nhật thông tin thành công.',
            ...$this->payload($request->setUserResolver(fn () => $user->fresh(['candidate', 'recruiter.company']))),
        ]);
    }

    /** POST /api/profile/avatar */
    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'avatar.required' => 'Vui lòng chọn tệp ảnh đại diện.',
            'avatar.image' => 'Tệp tải lên phải là hình ảnh hợp lệ.',
            'avatar.mimes' => 'Chỉ hỗ trợ ảnh định dạng JPG, JPEG, PNG hoặc WebP.',
            'avatar.max' => 'Kích thước ảnh không được vượt quá 2 MB.',
        ]);

        $user = $request->user();
        $disk = Storage::disk('local');
        $newPath = $disk->putFile('avatars', $request->file('avatar'));

        $this->deleteLocalAvatarFile($user->avatar);
        $user->update(['avatar' => $newPath]);

        return response()->json([
            'message' => 'Cập nhật ảnh đại diện thành công.',
            'avatar' => $user->fresh()->avatarUrl(),
        ]);
    }

    /** DELETE /api/profile/avatar */
    public function deleteAvatar(Request $request)
    {
        $user = $request->user();

        if ($user->avatar) {
            $this->deleteLocalAvatarFile($user->avatar);
            $user->update(['avatar' => null]);
        }

        return response()->json([
            'message' => 'Đã xóa ảnh đại diện.',
            'avatar' => null,
        ]);
    }

    /** GET /api/users/{id}/avatar */
    public function showUserAvatar(int $id)
    {
        $user = User::findOrFail($id);

        if (! $user->avatar || str_starts_with($user->avatar, 'http://') || str_starts_with($user->avatar, 'https://')) {
            abort(404, 'Người dùng chưa có ảnh đại diện.');
        }

        $disk = Storage::disk('local');
        abort_if(! $disk->exists($user->avatar), 404, 'Không tìm thấy ảnh đại diện.');

        return response()->file($disk->path($user->avatar), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function deleteLocalAvatarFile(?string $avatar): void
    {
        if (! $avatar || str_starts_with($avatar, 'http://') || str_starts_with($avatar, 'https://')) {
            return;
        }

        $disk = Storage::disk('local');
        if ($disk->exists($avatar)) {
            $disk->delete($avatar);
        }
    }

    private function payload(Request $request): array
    {
        $user = $request->user()->loadMissing(['candidate', 'recruiter.company']);

        $company = $user->recruiter?->company;

        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'avatar' => $user->avatarUrl(),
            'phone' => $user->role === 'candidate' ? $user->candidate?->phone : null,
            'address' => $user->role === 'candidate' ? $user->candidate?->address : null,
            'approved' => $user->role === 'recruiter' ? (bool) ($user->recruiter?->approved ?? false) : null,
            'company' => $user->role === 'recruiter' && $company ? [
                'name' => $company->name,
                'address' => $company->address,
                'website' => $company->website,
            ] : null,
        ];
    }
}
