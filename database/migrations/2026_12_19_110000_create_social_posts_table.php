<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Diffusion automatique sur les réseaux sociaux (Facebook, Instagram, LinkedIn) des articles et réalisations publiés.
 * Une ligne par contenu et par réseau : un contenu n'est jamais publié deux fois sur le même réseau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->morphs('shareable');
            $table->string('network', 20); // facebook, instagram, linkedin
            $table->string('status', 20)->default('pending'); // pending, sent, failed, skipped
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('external_id')->nullable();
            $table->string('external_url', 500)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['shareable_type', 'shareable_id', 'network']);
            $table->index(['status', 'updated_at']);
        });

        foreach (['posts', 'case_studies'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->boolean('share_on_social')->default(true);
                $table->text('social_message')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['posts', 'case_studies'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropColumn(['share_on_social', 'social_message']);
            });
        }
        Schema::dropIfExists('social_posts');
    }
};
