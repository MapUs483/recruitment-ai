<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('matching_configs', function (Blueprint $table) {
            $table->id();
            $table->decimal('skill_weight', 4, 2)->default(0.50);
            $table->decimal('experience_weight', 4, 2)->default(0.30);
            $table->decimal('education_weight', 4, 2)->default(0.20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matching_configs');
    }
};
