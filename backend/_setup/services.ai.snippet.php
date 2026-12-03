<?php
// Ghép vào backend/config/services.php: thêm mục 'ai' vào mảng được return, giữ nguyên các mục sẵn có.

    'ai' => [
        'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
        'token' => env('AI_SERVICE_TOKEN'),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 60),
    ],
