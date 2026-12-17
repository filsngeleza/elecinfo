<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M09 Paiements en ligne : transactions chez le prestataire, journal des notifications, remboursements. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // identifiant public (page de retour)
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 30);
            $table->string('method', 20); // mobile_money, card
            $table->string('operator', 20)->nullable(); // airtel, mpesa, orange, afrimoney
            $table->string('phone', 30)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3);
            $table->string('status', 20)->default('pending')->index(); // pending, succeeded, failed, refunded, partially_refunded
            $table->string('provider_reference', 120)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete(); // encaissement créé (M08)
            $table->decimal('refunded_amount', 14, 2)->default(0);
            $table->string('failure_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'provider_reference']);
        });

        // Journal de toutes les notifications reçues, valides ou non (audit, idempotence).
        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 30);
            $table->string('event_id', 120)->nullable();
            $table->boolean('signature_valid')->default(false)->index();
            $table->string('result', 30); // processed, duplicate, rejected, unknown_transaction, ignored
            $table->foreignId('online_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->text('payload')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['gateway', 'event_id']);
        });

        Schema::create('online_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_payment_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('reason');
            $table->string('status', 15); // succeeded, failed
            $table->string('provider_reference', 120)->nullable();
            $table->string('error')->nullable();
            $table->foreignId('credit_note_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->boolean('automatic')->default(false); // rapprochement fait sans intervention humaine
        });
    }

    public function down(): void
    {
        Schema::table('payment_allocations', fn (Blueprint $table) => $table->dropColumn('automatic'));
        foreach (['online_refunds', 'payment_webhook_events', 'online_payments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
