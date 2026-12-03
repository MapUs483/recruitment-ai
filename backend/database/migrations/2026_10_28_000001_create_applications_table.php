<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('candidates')->cascadeOnDelete();
            // Việc xóa CV đã nộp bị chặn ở CvController; cascade chỉ là lớp dự phòng.
            $table->foreignId('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->string('status', 20)->default('submitted'); // submitted | reviewing | interview | rejected | accepted
            $table->timestamp('applied_at')->useCurrent();
            $table->timestamps();

            // Chống ứng tuyển trùng: mỗi ứng viên chỉ một đơn cho mỗi tin.
            $table->unique(['job_id', 'candidate_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
