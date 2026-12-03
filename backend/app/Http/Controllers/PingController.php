<?php
namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Throwable;

class PingController extends Controller
{
    public function __invoke()
    {
        try {
            DB::select('select 1');
            $db = 'connected';
        } catch (Throwable $e) {
            $db = 'unavailable';
        }

        return response()->json([
            'status' => 'ok',
            'service' => 'backend',
            'database' => $db,
        ]);
    }
}
