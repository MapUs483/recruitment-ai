<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Laravel 11 tạo sẵn bảng `jobs` cho hàng đợi (queue), trùng tên với bảng tin tuyển dụng.
        // Dự án không dùng queue (QUEUE_CONNECTION=sync) nên xóa bảng mặc định rồi tạo lại đúng cấu trúc.
        Schema::dropIfExists('jobs');

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('location')->nullable();
            $table->string('salary', 100)->nullable();
            $table->string('status', 20)->default('open'); // open | closed
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
    }
};
