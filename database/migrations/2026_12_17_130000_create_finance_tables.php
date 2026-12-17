<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M08 Facturation et gestion financière : taux de change datés, factures (pro forma, acompte, définitive, avoir),
 * échéanciers, encaissements et rapprochement, bons de livraison, dépenses avec justificatif.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Taux de change datés : combien de CDF pour 1 USD à une date donnée.
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->date('rate_date');
            $table->string('currency', 3)->default('CDF');
            $table->decimal('rate', 14, 4);
            $table->string('source', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['currency', 'rate_date']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique(); // attribué à l'émission : PRO-, FAC- ou AV-
            $table->string('type', 20)->index(); // proforma, deposit, final, credit_note
            $table->string('status', 20)->default('draft')->index(); // draft, issued, partially_paid, paid, cancelled
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete(); // avoir → facture corrigée
            $table->string('title');
            $table->string('domain', 30)->nullable()->index();
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable(); // CDF pour 1 USD, figé à l'émission
            $table->date('issued_on')->nullable()->index();
            $table->date('due_on')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('deposits_deducted', 14, 2)->default(0);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('credited_total', 14, 2)->default(0);
            $table->decimal('balance', 14, 2)->default(0); // reste à payer
            $table->text('notes')->nullable();
            $table->text('reason')->nullable(); // motif d'un avoir
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 20)->default('u');
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Acomptes déduits d'une facture définitive (traçabilité).
        Schema::create('invoice_deposit_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete(); // facture définitive
            $table->foreignId('deposit_invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->unique(['invoice_id', 'deposit_invoice_id']);
        });

        Schema::create('payment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('label', 120);
            $table->date('due_on');
            $table->decimal('amount', 14, 2);
            $table->string('status', 10)->default('pending'); // pending, partial, paid
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Encaissements (espèces, banque, mobile money…). Un encaissement non rapproché reste dans la file de traitement.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique(); // ENC-AAAA-NNNN
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->date('received_on')->index();
            $table->string('method', 20)->index(); // cash, bank, mobile_money, cheque, card, other
            $table->string('external_reference', 120)->nullable(); // n° de transaction, de virement…
            $table->string('payer_name', 190)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->decimal('amount', 14, 2);
            $table->decimal('allocated', 14, 2)->default(0);
            $table->string('status', 15)->default('unmatched')->index(); // unmatched, partial, matched
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2); // dans la devise de l'encaissement
            $table->decimal('invoice_amount', 14, 2); // dans la devise de la facture
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique(); // BL-AAAA-NNNN
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete(); // commande = devis accepté
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_reference', 60)->nullable(); // bon de commande du client
            $table->date('delivered_on')->nullable();
            $table->string('delivery_address')->nullable();
            $table->string('received_by', 190)->nullable();
            $table->string('status', 15)->default('draft'); // draft, issued, delivered
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('delivery_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 20)->default('u');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('label');
            $table->string('category', 30)->index();
            $table->string('supplier_name', 190)->nullable();
            $table->date('spent_on')->index();
            $table->string('method', 20)->default('cash');
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('domain', 30)->nullable()->index();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // justificatif (GED)
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['expenses', 'delivery_note_items', 'delivery_notes', 'payment_allocations', 'payments', 'payment_schedules', 'invoice_deposit_deductions', 'invoice_items', 'invoices', 'exchange_rates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
