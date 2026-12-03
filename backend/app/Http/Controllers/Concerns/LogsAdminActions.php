<?php
namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

trait LogsAdminActions
{
    /** Ghi nhận thao tác quản trị vào log ứng dụng (storage/logs/laravel.log). */
    protected function logAdmin(Request $request, string $action, string $targetType, int $targetId, array $context = []): void
    {
        Log::info('ADMIN_ACTION', [
            'admin_id' => $request->user()->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ] + $context);
    }
}
