<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Portail technicien (M13) : pointage, matériel déclaré, incidents, signature client, synchronisation hors ligne. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('quote_id')->constrained()->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->string('signed_by_name')->nullable();
            $table->string('signature_path')->nullable();
            $table->text('report_notes')->nullable(); // rapport d'intervention saisi par le technicien
        });

        Schema::create('ticket_time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('minutes')->nullable();
            $table->decimal('cost', 12, 2)->nullable(); // minutes × coût horaire au moment du pointage
            $table->foreignId('project_expense_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'ended_at']);
        });

        Schema::create('ticket_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('price_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 20)->default('u');
            $table->string('status', 20)->default('declared'); // declared, validated, rejected
            $table->foreignId('declared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('type', 20); // safety, equipment
            $table->string('severity', 10)->default('medium'); // low, medium, high
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('description');
            $table->string('status', 20)->default('open'); // open, in_progress, closed
            $table->text('action_taken')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });

        Schema::create('tech_sync_ops', function (Blueprint $table) {
            $table->uuid('uuid')->primary(); // identifiant généré sur l'appareil : rejouer une saisie ne crée pas de doublon
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('result', 10); // ok, rejected
            $table->string('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['tech_sync_ops', 'incidents', 'ticket_materials', 'ticket_time_entries'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn(['signed_at', 'signed_by_name', 'signature_path', 'report_notes']);
        });
    }
};
