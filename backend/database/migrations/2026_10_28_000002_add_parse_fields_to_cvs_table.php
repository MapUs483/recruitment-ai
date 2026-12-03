<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->longText('raw_text')->nullable()->after('file_path');
            $table->string('parse_status', 20)->default('pending')->after('raw_text'); // pending | success | failed
        });
    }

    public function down(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->dropColumn(['raw_text', 'parse_status']);
        });
    }
};
