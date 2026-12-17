<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Gestion documentaire (M16) : dossiers, documents versionnés, droits par dossier et par rôle. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('document_folders')->nullOnDelete();
            $table->string('name', 120);
            $table->json('allowed_roles')->nullable(); // null : tout le personnel ayant documents.view
            $table->boolean('sensitive')->default(false); // chaque consultation est journalisée
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 190)->index();
            $table->string('category', 30)->index(); // voir App\Models\Document::CATEGORIES
            $table->json('tags')->nullable();
            $table->string('tags_index', 500)->nullable()->index(); // étiquettes à plat pour la recherche
            $table->nullableMorphs('documentable'); // projet, site client, équipement, intervention…
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('visible_to_client')->default(false);
            $table->timestamp('locked_at')->nullable(); // PV signé, document figé : plus de nouvelle version
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('current_version')->default(0);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('original_name', 190);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->string('note', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_folders');
    }
};
