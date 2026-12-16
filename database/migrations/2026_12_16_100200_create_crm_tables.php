<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module M02 : CRM (prospects, clients, contacts, sites, interactions, opportunités).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('individual'); // individual, company
            $table->string('status', 20)->default('prospect')->index(); // prospect, client, inactive
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('rccm')->nullable();
            $table->string('id_nat')->nullable();
            $table->string('nif')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone', 40)->nullable()->index();
            $table->string('whatsapp', 40)->nullable();
            $table->string('address')->nullable();
            $table->string('commune', 80)->nullable();
            $table->string('city', 80)->default('Kinshasa');
            $table->string('source', 30)->default('web'); // web, whatsapp, phone, fair, referral, walk_in, other
            $table->json('domains')->nullable();
            $table->string('segment', 40)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->timestamp('marketing_consent_at')->nullable();
            $table->string('locale', 5)->default('fr');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('role')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('client_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('commune', 80)->nullable();
            $table->string('city', 80)->default('Kinshasa');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('access_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20); // call, email, visit, message, note, web_form
            $table->string('subject');
            $table->text('body')->nullable();
            $table->nullableMorphs('related');
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
        });

        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('domain', 30)->nullable();
            $table->string('stage', 20)->default('new')->index(); // new, qualified, proposal, negotiation, won, lost
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->unsignedTinyInteger('probability')->default(10);
            $table->date('expected_close_on')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('quote_request_id')->nullable()->index();
            $table->string('lost_reason')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('crm_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->nullableMorphs('related');
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['crm_tasks', 'opportunities', 'interactions', 'client_sites', 'client_contacts', 'clients'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
