<?php
use App\Http\Controllers\AdminJobController;
use App\Http\Controllers\AdminRecruiterController;
use App\Http\Controllers\AdminStatsController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CandidateMatchingController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CvController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\MatchingController;
use App\Http\Controllers\PingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\ScreeningController;
use App\Http\Controllers\SocialAuthController;
use Illuminate\Support\Facades\Route;

// API mẫu kiểm tra kết nối Backend - Database
Route::get('/ping', PingController::class);

// Công khai (UC01, UC02, UC07, UC08 không yêu cầu đăng nhập)
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
    ->whereIn('provider', ['google', 'facebook', 'github']);
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->whereIn('provider', ['google', 'facebook', 'github']);
Route::post('/auth/{provider}/social-login', [SocialAuthController::class, 'socialLogin'])
    ->whereIn('provider', ['google', 'facebook', 'github'])
    ->middleware('throttle:15,1');
Route::post('/auth/{provider}/configure', [SocialAuthController::class, 'configure'])
    ->whereIn('provider', ['google', 'facebook', 'github'])
    ->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:api');
Route::get('/skills', SkillController::class);
Route::get('/jobs', [JobController::class, 'index']);
Route::get('/jobs/{id}', [JobController::class, 'show'])->whereNumber('id');
Route::get('/users/{id}/avatar', [ProfileController::class, 'showUserAvatar'])->whereNumber('id');

// Tài khoản đã đăng nhập (tất cả vai trò)
Route::middleware(['auth:api', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::delete('/profile/avatar', [ProfileController::class, 'deleteAvatar']);
});

// Ứng viên
Route::middleware(['auth:api', 'active', 'role:candidate'])->group(function () {

    Route::get('/cvs', [CvController::class, 'index']);
    Route::post('/cvs', [CvController::class, 'store']);
    Route::post('/cvs/upload', [CvController::class, 'upload']);
    Route::get('/cvs/{id}', [CvController::class, 'show'])->whereNumber('id');
    Route::put('/cvs/{id}', [CvController::class, 'update'])->whereNumber('id');
    Route::delete('/cvs/{id}', [CvController::class, 'destroy'])->whereNumber('id');
    Route::get('/cvs/{id}/file', [CvController::class, 'file'])->whereNumber('id');
    Route::get('/cvs/{id}/image', [CvController::class, 'image'])->whereNumber('id');
    Route::post('/cvs/{id}/image', [CvController::class, 'uploadImage'])->whereNumber('id');
    Route::delete('/cvs/{id}/image', [CvController::class, 'deleteImage'])->whereNumber('id');
    Route::post('/cvs/{id}/parse', [CvController::class, 'parse'])->whereNumber('id')->middleware('throttle:15,1');

    Route::post('/applications', [ApplicationController::class, 'store']);
    Route::get('/applications/me', [ApplicationController::class, 'mine']);

    Route::get('/candidate/recommendations', [CandidateMatchingController::class, 'recommendations']);
    Route::post('/candidate/matching/ai', [CandidateMatchingController::class, 'ai'])->middleware('throttle:30,1');
});

// Nhà tuyển dụng
Route::middleware(['auth:api', 'active', 'role:recruiter'])->group(function () {
    Route::get('/company', [CompanyController::class, 'show']);
    Route::put('/company', [CompanyController::class, 'update']);
    Route::get('/company/jobs', [JobController::class, 'mine']);

    Route::post('/jobs', [JobController::class, 'store']);
    Route::put('/jobs/{id}', [JobController::class, 'update'])->whereNumber('id');
    Route::delete('/jobs/{id}', [JobController::class, 'destroy'])->whereNumber('id');

    Route::get('/jobs/{id}/applications', [ApplicationController::class, 'forJob'])->whereNumber('id');
    Route::get('/jobs/{id}/applications/export', [ApplicationController::class, 'exportCsv'])->whereNumber('id');
    Route::patch('/jobs/{id}/applications/bulk-status', [ApplicationController::class, 'bulkUpdateStatus'])->whereNumber('id');
    Route::patch('/applications/{id}/status', [ApplicationController::class, 'updateStatus'])->whereNumber('id');
    Route::patch('/applications/{id}/note', [ApplicationController::class, 'updateNote'])->whereNumber('id');
    Route::get('/applications/{id}/cv', [ApplicationController::class, 'cv'])->whereNumber('id');
    Route::get('/applications/{id}/cv/file', [ApplicationController::class, 'cvFile'])->whereNumber('id');
    Route::get('/applications/{id}/cv/image', [ApplicationController::class, 'cvImage'])->whereNumber('id');

    Route::get('/matching/basic', [MatchingController::class, 'basic']);
    Route::post('/matching/ai', [MatchingController::class, 'ai'])->middleware('throttle:30,1');
    Route::post('/jobs/{id}/screening', [ScreeningController::class, 'run'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('/jobs/{id}/screening', [ScreeningController::class, 'index'])->whereNumber('id');
    Route::patch('/jobs/{id}/screening/bulk-review', [ScreeningController::class, 'bulkReview'])->whereNumber('id');
    Route::post('/jobs/{id}/screening/bulk-interview', [ScreeningController::class, 'bulkInterview'])->whereNumber('id');
    Route::patch('/jobs/{id}/screening/{applicationId}/review', [ScreeningController::class, 'review'])
        ->whereNumber('id')->whereNumber('applicationId');
    Route::post('/jobs/{id}/screening/{applicationId}/interview', [ScreeningController::class, 'interview'])
        ->whereNumber('id')->whereNumber('applicationId');
});

// Admin
Route::middleware(['auth:api', 'active', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::patch('/users/{id}', [AdminUserController::class, 'update'])->whereNumber('id');

    Route::get('/jobs', [AdminJobController::class, 'index']);
    Route::patch('/jobs/{id}', [AdminJobController::class, 'update'])->whereNumber('id');
    Route::delete('/jobs/{id}', [AdminJobController::class, 'destroy'])->whereNumber('id');

    Route::get('/recruiters', [AdminRecruiterController::class, 'index']);
    Route::patch('/recruiters/{id}', [AdminRecruiterController::class, 'update'])->whereNumber('id');

    Route::get('/stats', AdminStatsController::class);
});
