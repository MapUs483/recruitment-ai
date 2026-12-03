<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Cv;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait ServesCvImage
{
    private function cvImageResponse(Cv $cv): BinaryFileResponse
    {
        $disk = Storage::disk('local');

        abort_if(
            ! $cv->image_path || ! $disk->exists($cv->image_path),
            404,
            'CV này chưa có ảnh đại diện.'
        );

        return response()->file($disk->path($cv->image_path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
