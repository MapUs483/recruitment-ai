<?php
namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'], // cast 'hashed' sẽ băm
                'role' => 'candidate',
            ]);

            $user->candidate()->create([
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
            ]);

            return $user;
        });

        $token = auth('api')->login($user);

        return response()->json([
            'message' => 'Đăng ký thành công.',
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(LoginRequest $request)
    {
        $token = auth('api')->attempt($request->only('email', 'password'));

        // Thông báo chung, không tiết lộ email hay mật khẩu sai.
        if (! $token) {
            return response()->json([
                'message' => 'Email hoặc mật khẩu không đúng.',
            ], 401);
        }

        $user = auth('api')->user();

        // PB16: tài khoản bị khóa không đăng nhập được.
        if ($user->status === 'locked') {
            auth('api')->logout(); // vô hiệu hóa token vừa cấp

            return response()->json([
                'message' => 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.',
                'code' => 'account_locked',
            ], 403);
        }

        return response()->json([
            'message' => 'Đăng nhập thành công.',
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function logout()
    {
        auth('api')->logout();

        return response()->json([
            'message' => 'Đăng xuất thành công.',
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'avatar' => $user->avatarUrl(),
        ];
    }
}
