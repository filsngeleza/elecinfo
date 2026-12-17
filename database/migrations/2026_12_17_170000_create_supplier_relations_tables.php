<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fournisseurs et partenaires (M15) : contacts, contrats avec échéances, documents administratifs,
 * évaluations, consultations (comparaison d'offres). Les partenaires existants (M01) gagnent une catégorie
 * et des coordonnées ; leur autorisation d'affichage reste la condition de publication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('role')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('kind'); // technique, commercial
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
        });

        Schema::create('third_party_contracts', function (Blueprint $table) {
            $table->id();
            $table->morphs('contractable'); // fournisseur ou partenaire
            $table->string('title');
            $table->string('reference', 80)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('notice_days')->default(0); // préavis de résiliation
            $table->unsignedSmallInteger('alert_days')->default(30);  // alerte X jours avant l'échéance (préavis inclus)
            $table->date('alerted_on')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // rccm, id_nat, nif, attestation_fiscale, attestation_cnss, assurance, agrement, autre
            $table->string('reference', 120)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->date('alerted_on')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->unique()->constrained()->nullOnDelete(); // une note par commande
            $table->unsignedTinyInteger('quality');
            $table->unsignedTinyInteger('delay');
            $table->unsignedTinyInteger('price');
            $table->string('comment')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sourcing_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique(); // CONS-AAAA-NNNN
            $table->string('title');
            $table->text('need')->nullable();
            $table->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 15)->default('open'); // open, decided, cancelled
            $table->unsignedBigInteger('selected_offer_id')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sourcing_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2); // total de l'offre
            $table->string('currency', 3)->default('USD');
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['sourcing_request_id', 'supplier_id']);
        });
    }

    public function down(): void
    {
        foreach (['sourcing_offers', 'sourcing_requests', 'supplier_ratings', 'supplier_documents', 'third_party_contracts', 'supplier_contacts'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('partners', fn (Blueprint $table) => $table->dropColumn(['category', 'contact_name', 'email', 'phone', 'notes']));
    }
};
