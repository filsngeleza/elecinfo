<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modules M03 (demandes de devis et devis), M04 (interventions), M10 (simulations solaires).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('domain', 30)->index();
            $table->string('source', 20)->default('web'); // web, simulator, portal, backoffice
            $table->string('status', 20)->default('new')->index(); // new, qualified, visit_scheduled, quoted, won, lost, cancelled
            $table->json('answers')->nullable();
            $table->text('description');
            $table->string('site_address')->nullable();
            $table->string('commune', 80)->nullable();
            $table->string('timeline', 30)->nullable();
            $table->string('budget_range', 30)->nullable();
            $table->date('preferred_visit_date')->nullable();
            $table->string('preferred_contact', 20)->default('phone');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('visit_at')->nullable();
            $table->foreignId('visit_technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('visit_confirmed_at')->nullable();
            $table->unsignedBigInteger('simulation_id')->nullable();
            $table->string('locale', 5)->default('fr');
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('price_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('domain', 30)->index();
            $table->string('name');
            $table->string('unit', 20)->default('u');
            $table->decimal('unit_price', 12, 2);
            $table->string('currency', 3)->default('USD');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->index(); // attribué à l'émission, numérotation continue, partagé par les versions
            $table->uuid('group_uuid')->index();                 // toutes les versions d'un même devis
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('status', 20)->default('draft')->index(); // draft, pending_approval, approved, sent, accepted, refused, expired, superseded, converted
            $table->string('currency', 3)->default('USD');
            $table->date('valid_until')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('public_token_hash', 64)->nullable()->unique();
            $table->timestamp('responded_at')->nullable();
            $table->string('response_ip', 45)->nullable();
            $table->string('response_name')->nullable();
            $table->text('refusal_reason')->nullable();
            $table->nullableMorphs('converted_to');
            $table->timestamps();
            $table->unique(['group_uuid', 'version']);
            $table->unique(['number', 'version']);
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('price_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 20)->default('u');
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Compteurs de numérotation continue (devis, demandes, interventions) par année.
        Schema::create('sequences', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_value')->default(0);
            $table->unique(['name', 'year']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_site_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->string('domain', 30)->index();
            $table->string('type', 20)->default('depannage'); // installation, preventive, corrective, depannage
            $table->string('priority', 10)->default('normal')->index(); // urgent, high, normal, low
            $table->string('status', 20)->default('new')->index(); // new, planned, en_route, in_progress, on_hold, resolved, closed, cancelled
            $table->string('title');
            $table->text('description');
            $table->string('equipment')->nullable();
            $table->string('site_address')->nullable();
            $table->string('commune', 80)->nullable();
            $table->string('source', 20)->default('web');
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('materials')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('locale', 5)->default('fr');
            $table->timestamps();
        });

        Schema::create('ticket_user', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['ticket_id', 'user_id']);
        });

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('note')->nullable();
            $table->boolean('visible_to_client')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('solar_simulations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->json('inputs');
            $table->json('results');
            $table->string('locale', 5)->default('fr');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['solar_simulations', 'ticket_events', 'ticket_user', 'tickets', 'sequences', 'quote_items', 'quotes', 'price_items', 'quote_requests'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
