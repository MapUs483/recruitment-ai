<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('matching_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $table->foreignId('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->decimal('score', 5, 2);
            $table->json('matched_skills');
            $table->json('missing_skills');
            $table->timestamps();

            // Mỗi cặp (tin, CV) giữ một kết quả mới nhất.
            $table->unique(['job_id', 'cv_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matching_results');
    }
};
