<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M19 : questions posées à l'assistant du site, suggestions de qualification et leur correction. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistant_logs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 500);
            $table->string('locale', 5);
            $table->boolean('answered');
            $table->json('results')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('ai_suggestions', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('field', 30);
            $table->string('suggested', 50)->nullable();
            $table->decimal('confidence', 4, 2)->default(0);
            $table->json('matched')->nullable();
            $table->string('final', 50)->nullable();
            $table->string('status', 15)->default('pending'); // pending, accepted, corrected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_suggestions');
        Schema::dropIfExists('ai_assistant_logs');
    }
};
