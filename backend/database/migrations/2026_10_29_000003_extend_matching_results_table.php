<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('matching_results', function (Blueprint $table) {
            $table->string('method', 10)->default('basic')->after('cv_id'); // basic | ai
            $table->decimal('skill_score', 5, 2)->nullable()->after('score');
            $table->decimal('experience_score', 5, 2)->nullable()->after('skill_score');
            $table->decimal('education_score', 5, 2)->nullable()->after('experience_score');
            $table->json('matched_criteria')->nullable()->after('missing_skills');
            $table->json('missing_criteria')->nullable()->after('matched_criteria');
            $table->text('explanation')->nullable()->after('missing_criteria');

            $table->index(['job_id', 'score']); // phục vụ lọc, sắp xếp ứng viên theo điểm
        });
    }

    public function down(): void
    {
        Schema::table('matching_results', function (Blueprint $table) {
            $table->dropIndex(['job_id', 'score']);
            $table->dropColumn([
                'method', 'skill_score', 'experience_score', 'education_score',
                'matched_criteria', 'missing_criteria', 'explanation',
            ]);
        });
    }
};
