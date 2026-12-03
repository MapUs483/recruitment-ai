<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->unsignedSmallInteger('openings')->default(1);
            $table->decimal('min_score', 5, 2)->default(60);
            $table->unsignedTinyInteger('shortlist_ratio')->default(3);
        });

        Schema::table('job_skills', function (Blueprint $table) {
            $table->boolean('required')->default(false);
        });

        Schema::table('matching_results', function (Blueprint $table) {
            $table->string('stage', 24)->default('unprocessed');
            $table->unsignedInteger('rank')->nullable();
            $table->decimal('confidence', 5, 2)->nullable();
            $table->text('eligibility_reason')->nullable();
            $table->index(['job_id', 'stage', 'rank']);
        });
    }

    public function down(): void
    {
        Schema::table('matching_results', function (Blueprint $table) {
            $table->dropIndex(['job_id', 'stage', 'rank']);
            $table->dropColumn(['stage', 'rank', 'confidence', 'eligibility_reason']);
        });

        Schema::table('job_skills', function (Blueprint $table) {
            $table->dropColumn('required');
        });

        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn(['openings', 'min_score', 'shortlist_ratio']);
        });
    }
};
