<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SocialAuthController extends Controller
{
    private const PROVIDERS = ['google', 'facebook', 'github'];

    /**
     * GET /api/auth/{provider}/redirect
     * Trả về URL OAuth thật nếu đã cấu hình CLIENT_ID/SECRET trong .env,
     * hoặc báo mode = 'demo' để frontend hiển thị hộp thoại chọn tài khoản.
     */
    public function redirect(string $provider)
    {
        $this->ensureValidProvider($provider);

        $clientId = config("services.{$provider}.client_id");
        $clientSecret = config("services.{$provider}.client_secret");
        $redirectUri = config("services.{$provider}.redirect");

        if (empty($clientId) || empty($clientSecret)) {
            return response()->json([
                'mode' => 'demo',
                'provider' => $provider,
            ]);
        }

        $url = match ($provider) {
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'openid email profile',
                'access_type' => 'online',
                'prompt' => 'select_account',
            ]),
            'facebook' => 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'email,public_profile',
            ]),
            'github' => 'https://github.com/login/oauth/authorize?' . http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'scope' => 'read:user user:email',
            ]),
        };

        return response()->json([
            'mode' => 'oauth',
            'provider' => $provider,
            'url' => $url,
        ]);
    }

    /**
     * GET /api/auth/{provider}/callback
     * Xử lý callback từ Google / Facebook / GitHub OAuth2 và chuyển hướng về Frontend.
     */
    public function callback(Request $request, string $provider)
    {
        $this->ensureValidProvider($provider);
        $frontendUrl = rtrim(config('services.frontend_url', 'http://localhost:5173'), '/');

        if ($request->has('error') || ! $request->filled('code')) {
            return redirect($frontendUrl . '/login?oauth_error=' . urlencode('Đã hủy hoặc xác thực không thành công.'));
        }

        try {
            $socialProfile = $this->fetchProviderProfile($provider, (string) $request->query('code'));
        } catch (\Throwable $e) {
            return redirect($frontendUrl . '/login?oauth_error=' . urlencode($e->getMessage()));
        }

        [$user] = $this->findOrCreateSocialUser(
            $provider,
            $socialProfile['id'],
            $socialProfile['name'],
            $socialProfile['email'],
            $socialProfile['avatar'] ?? null
        );

        if ($user->status === 'locked') {
            return redirect($frontendUrl . '/login?locked=1');
        }

        $token = auth('api')->login($user);
        $encodedUser = base64_encode(json_encode($this->userPayload($user)));

        return redirect($frontendUrl . '/login?oauth_token=' . urlencode($token) . '&oauth_user=' . urlencode($encodedUser));
    }

    /**
     * POST /api/auth/{provider}/social-login
     * Đăng nhập hoặc tự động đăng ký tài khoản thông qua mạng xã hội (Google, Facebook, GitHub).
     */
    public function socialLogin(Request $request, string $provider)
    {
        $this->ensureValidProvider($provider);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'provider_id' => ['nullable', 'string', 'max:191'],
            'avatar' => ['nullable', 'string', 'max:500'],
        ], [
            'email.required' => 'Vui lòng nhập hoặc chọn địa chỉ email.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
            'name.required' => 'Vui lòng nhập họ và tên hiển thị.',
        ]);

        $providerId = ($data['provider_id'] ?? null) ?: $provider . '_' . md5(strtolower(trim($data['email'])));

        [$user, $isNew] = $this->findOrCreateSocialUser(
            $provider,
            $providerId,
            trim($data['name']),
            strtolower(trim($data['email'])),
            $data['avatar'] ?? null
        );

        if ($user->status === 'locked') {
            return response()->json([
                'message' => 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.',
                'code' => 'account_locked',
            ], 403);
        }

        $token = auth('api')->login($user);

        return response()->json([
            'message' => $isNew ? 'Đăng ký và đăng nhập thành công.' : 'Đăng nhập thành công.',
            'token' => $token,
            'user' => $this->userPayload($user),
            'is_new_user' => $isNew,
        ], $isNew ? 201 : 200);
    }

    /**
     * POST /api/auth/{provider}/configure
     * Lưu nhanh CLIENT_ID và CLIENT_SECRET vào file .env (chỉ cho phép ở môi trường local)
     * và trả về URL chuyển hướng OAuth2 thật.
     */
    public function configure(Request $request, string $provider)
    {
        $this->ensureValidProvider($provider);

        if (! app()->isLocal()) {
            abort(403, 'Chỉ hỗ trợ cấu hình nhanh trên môi trường local.');
        }

        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['required', 'string', 'max:255'],
        ], [
            'client_id.required' => 'Vui lòng nhập Client ID (hoặc App ID).',
            'client_secret.required' => 'Vui lòng nhập Client Secret (hoặc App Secret).',
        ]);

        $clientId = trim($data['client_id']);
        $clientSecret = trim($data['client_secret']);
        $prefix = strtoupper($provider);

        $envPath = base_path('.env');
        if (file_exists($envPath) && is_writable($envPath)) {
            $envContent = file_get_contents($envPath);
            $envContent = $this->setEnvValue($envContent, "{$prefix}_CLIENT_ID", $clientId);
            $envContent = $this->setEnvValue($envContent, "{$prefix}_CLIENT_SECRET", $clientSecret);
            file_put_contents($envPath, $envContent);
        }

        config([
            "services.{$provider}.client_id" => $clientId,
            "services.{$provider}.client_secret" => $clientSecret,
        ]);

        return $this->redirect($provider);
    }

    private function setEnvValue(string $envContent, string $key, string $value): string
    {
        $escaped = preg_match('/\s/', $value) ? '"' . addslashes($value) . '"' : $value;
        $pattern = "/^{$key}=.*$/m";
        if (preg_match($pattern, $envContent)) {
            return preg_replace($pattern, "{$key}={$escaped}", $envContent);
        }

        return rtrim($envContent) . "\n{$key}={$escaped}\n";
    }

    private function ensureValidProvider(string $provider): void
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            abort(404, 'Nhà cung cấp đăng nhập không được hỗ trợ.');
        }
    }

    /**
     * @return array{0: User, 1: bool}
     */
    private function findOrCreateSocialUser(
        string $provider,
        string $providerId,
        string $name,
        string $email,
        ?string $avatar = null
    ): array {
        return DB::transaction(function () use ($provider, $providerId, $name, $email, $avatar) {
            $user = User::where('provider', $provider)
                ->where('provider_id', $providerId)
                ->first();

            if (! $user) {
                $user = User::where('email', $email)->first();
            }

            if ($user) {
                $updates = [];
                if (! $user->provider) {
                    $updates['provider'] = $provider;
                }
                if (! $user->provider_id) {
                    $updates['provider_id'] = $providerId;
                }
                if ($avatar && ! $user->avatar) {
                    $updates['avatar'] = $avatar;
                }
                if (! empty($updates)) {
                    $user->update($updates);
                }

                if ($user->role === 'candidate') {
                    $user->candidate()->firstOrCreate([]);
                }

                return [$user, false];
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(32),
                'role' => 'candidate',
                'provider' => $provider,
                'provider_id' => $providerId,
                'avatar' => $avatar,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();
            $user->candidate()->create([]);

            return [$user, true];
        });
    }

    private function httpClient()
    {
        return Http::when(
            app()->isLocal() && empty(ini_get('curl.cainfo')),
            fn ($http) => $http->withoutVerifying()
        );
    }

    /**
     * @return array{id: string, name: string, email: string, avatar: ?string}
     */
    private function fetchProviderProfile(string $provider, string $code): array
    {
        $clientId = config("services.{$provider}.client_id");
        $clientSecret = config("services.{$provider}.client_secret");
        $redirectUri = config("services.{$provider}.redirect");

        if ($provider === 'google') {
            $tokenRes = $this->httpClient()->asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
                'code' => $code,
            ])->throw()->json();

            $profile = $this->httpClient()->withToken($tokenRes['access_token'])
                ->get('https://www.googleapis.com/oauth2/v3/userinfo')
                ->throw()
                ->json();

            if (empty($profile['email'])) {
                throw new \RuntimeException('Tài khoản Google không cung cấp địa chỉ email.');
            }

            return [
                'id' => (string) $profile['sub'],
                'name' => $profile['name'] ?? explode('@', $profile['email'])[0],
                'email' => $profile['email'],
                'avatar' => $profile['picture'] ?? null,
            ];
        }

        if ($provider === 'facebook') {
            $tokenRes = $this->httpClient()->get('https://graph.facebook.com/v19.0/oauth/access_token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'code' => $code,
            ])->throw()->json();

            $profile = $this->httpClient()->get('https://graph.facebook.com/me', [
                'fields' => 'id,name,email,picture.type(large)',
                'access_token' => $tokenRes['access_token'],
            ])->throw()->json();

            $email = $profile['email'] ?? ($profile['id'] . '@facebook.oauth.local');

            return [
                'id' => (string) $profile['id'],
                'name' => $profile['name'] ?? 'Facebook User',
                'email' => $email,
                'avatar' => $profile['picture']['data']['url'] ?? null,
            ];
        }

        // GitHub
        $tokenRes = $this->httpClient()->acceptJson()->asForm()->post('https://github.com/login/oauth/access_token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ])->throw()->json();

        $accessToken = $tokenRes['access_token'] ?? null;
        if (! $accessToken) {
            throw new \RuntimeException('Không lấy được access token từ GitHub.');
        }

        $profile = $this->httpClient()->withToken($accessToken)
            ->withHeaders(['User-Agent' => 'Recruitment-AI'])
            ->get('https://api.github.com/user')
            ->throw()
            ->json();

        $email = $profile['email'] ?? null;
        if (! $email) {
            $emails = $this->httpClient()->withToken($accessToken)
                ->withHeaders(['User-Agent' => 'Recruitment-AI'])
                ->get('https://api.github.com/user/emails')
                ->json();
            if (is_array($emails)) {
                foreach ($emails as $item) {
                    if (! empty($item['primary']) && ! empty($item['email'])) {
                        $email = $item['email'];
                        break;
                    }
                }
                if (! $email && ! empty($emails[0]['email'])) {
                    $email = $emails[0]['email'];
                }
            }
        }

        $email = $email ?: (($profile['login'] ?? $profile['id']) . '@users.noreply.github.com');

        return [
            'id' => (string) $profile['id'],
            'name' => $profile['name'] ?: ($profile['login'] ?? 'GitHub User'),
            'email' => $email,
            'avatar' => $profile['avatar_url'] ?? null,
        ];
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'provider' => $user->provider,
            'avatar' => $user->avatarUrl(),
        ];
    }
}
