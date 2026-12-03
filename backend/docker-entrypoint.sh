#!/usr/bin/env sh
set -eu

mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

echo "Waiting for database connection..."
php -r '
$host = getenv("DB_HOST") ?: "127.0.0.1";
$port = getenv("DB_PORT") ?: "3306";
$db = getenv("DB_DATABASE") ?: "railway";
$user = getenv("DB_USERNAME") ?: "root";
$pass = getenv("DB_PASSWORD") ?: "";
$lastError = "";
for ($i = 0; $i < 30; $i++) {
    try {
        new PDO("mysql:host=$host;port=$port;dbname=$db", $user, $pass, [PDO::ATTR_TIMEOUT => 2]);
        exit(0);
    } catch (Throwable $e) {
        $lastError = $e->getMessage();
        sleep(2);
    }
}
fwrite(STDERR, "Database connection timed out: " . $lastError . "\n");
exit(1);
'

php artisan migrate --force

USER_COUNT="$(php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Models\User::count();')"
if [ "${USER_COUNT:-0}" = "0" ]; then
    php artisan db:seed --force
    php artisan db:seed --class=ScreeningDemoSeeder --force
fi

export PHP_CLI_SERVER_WORKERS=4
exec php artisan serve --no-reload --host=0.0.0.0 --port="${PORT:-8080}"
