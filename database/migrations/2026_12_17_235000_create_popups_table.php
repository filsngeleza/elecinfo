<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fenêtres publicitaires (pop-up) du site public, gérées dans « Site web > Pop-up publicitaires ». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('popups', function (Blueprint $table) {
            $table->id();
            $table->string('name');                 // nom interne, non affiché
            $table->json('title');
            $table->json('body')->nullable();
            $table->json('cta_label')->nullable();
            $table->string('cta_url', 500)->nullable();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('status', 20)->default('draft');
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('unpublish_at')->nullable();
            $table->string('pages', 20)->default('all');          // all | home
            $table->string('frequency', 20)->default('daily');    // session | daily | weekly | once
            $table->unsignedSmallInteger('delay_seconds')->default(5);
            $table->integer('position')->default(0);
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('clicks_count')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['status', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('popups');
    }
};
