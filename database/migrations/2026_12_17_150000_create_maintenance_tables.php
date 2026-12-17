<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M11 Maintenance préventive et corrective (GMAO) : registre des équipements (QR code), contrats et SLA,
 * plans de maintenance par type d'équipement, pannes (MTBF, MTTR, disponibilité), pièces de rechange.
 * Les ordres de travail sont des interventions M04 (table tickets).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique(); // CTR-AAAA-NNNN
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('scope')->nullable(); // périmètre
            $table->string('visit_frequency', 20)->default('quarterly'); // monthly, quarterly, semiannual, annual
            $table->unsignedSmallInteger('response_hours'); // SLA : délai maximal entre signalement et arrivée
            $table->unsignedSmallInteger('resolution_hours')->nullable(); // SLA : délai maximal de remise en service
            $table->decimal('price', 14, 2)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->string('billing_period', 20)->default('annual'); // monthly, quarterly, annual
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 15)->default('active'); // active, suspended, ended
            $table->timestamps();
        });

        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // EQP-AAAA-NNNN, imprimé sur l'étiquette
            $table->string('qr_token', 40)->unique(); // jeton aléatoire du QR code (n'expose pas l'identifiant)
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('maintenance_contract_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30)->index();
            $table->string('name');
            $table->string('brand', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->text('specifications')->nullable();
            $table->string('location')->nullable(); // emplacement sur le site
            $table->date('installed_on')->nullable();
            $table->date('manufacturer_warranty_until')->nullable();
            $table->date('elecinfo_warranty_until')->nullable();
            $table->date('manufacturer_warranty_alerted_on')->nullable();
            $table->date('elecinfo_warranty_alerted_on')->nullable();
            $table->string('status', 20)->default('in_service'); // in_service, down, decommissioned
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('maintenance_plans', function (Blueprint $table) {
            $table->id();
            $table->string('equipment_type', 30)->index();
            $table->string('name');
            $table->unsignedSmallInteger('interval_days');
            $table->unsignedSmallInteger('lead_days')->default(7); // ordre de travail créé et client prévenu X jours avant
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('checklist')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // Échéance de chaque plan pour chaque équipement.
        Schema::create('equipment_plan_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('maintenance_plan_id')->constrained()->cascadeOnDelete();
            $table->date('next_due_on');
            $table->date('last_done_on')->nullable();
            $table->date('overdue_alerted_on')->nullable();
            $table->timestamps();
            $table->unique(['equipment_id', 'maintenance_plan_id']);
        });

        Schema::create('equipment_failures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('failed_at');
            $table->timestamp('restored_at')->nullable();
            $table->string('cause', 30)->nullable(); // electrique, surtension, usure, mauvaise_utilisation, environnement, autre
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('equipment_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('reference', 120)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->unsignedSmallInteger('replace_every_months')->nullable();
            $table->timestamps();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('equipment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('maintenance_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('maintenance_contract_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('arrived_at')->nullable(); // arrivée du technicien sur site
            $table->timestamp('sla_response_due_at')->nullable();
            $table->boolean('sla_breached')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('equipment_id');
            $table->dropConstrainedForeignId('maintenance_plan_id');
            $table->dropConstrainedForeignId('maintenance_contract_id');
            $table->dropColumn(['arrived_at', 'sla_response_due_at', 'sla_breached']);
        });
        foreach (['equipment_parts', 'equipment_failures', 'equipment_plan_states', 'maintenance_plans', 'equipment', 'maintenance_contracts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
