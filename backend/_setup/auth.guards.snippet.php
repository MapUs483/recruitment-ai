<?php
// Ghép vào backend/config/auth.php (sau khi chạy: php artisan config:publish auth)
// Thay mục 'guards' bằng khối dưới đây, giữ nguyên các mục còn lại của file.

'guards' => [
    'web' => [
        'driver' => 'session',
        'provider' => 'users',
    ],
    'api' => [
        'driver' => 'jwt',
        'provider' => 'users',
    ],
],
