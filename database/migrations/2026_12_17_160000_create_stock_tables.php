<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stocks et approvisionnements (M07) : articles, entrepôts et emplacements, mouvements tracés, numéros de série,
 * réservations, fournisseurs et prix d'achat, demandes d'achat, bons de commande, réceptions, inventaires physiques.
 * Les fournisseurs sont enrichis par le module M15.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('categories')->nullable(); // solaire, electricite, informatique…
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address')->nullable();
            $table->string('country', 60)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->string('payment_terms')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable(); // délai habituel annoncé
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['warehouse_id', 'code']);
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 60)->unique();
            $table->string('name');
            $table->string('category', 40)->index();
            $table->string('brand')->nullable();
            $table->string('unit', 20)->default('u');
            $table->boolean('serial_tracked')->default(false);
            $table->decimal('min_qty', 12, 2)->default(0);     // seuil d'alerte
            $table->decimal('reorder_qty', 12, 2)->default(0); // quantité de réapprovisionnement
            $table->decimal('avg_cost', 14, 4)->default(0);    // coût moyen pondéré, USD
            $table->foreignId('price_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete(); // fiche catalogue / boutique
            $table->string('qr_token', 40)->unique();
            $table->date('low_stock_alerted_on')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_location_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['stock_item_id', 'stock_location_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_location_id')->constrained();
            $table->string('direction', 3); // in, out
            $table->decimal('quantity', 12, 2); // toujours positive
            $table->string('reason', 20); // purchase, project, ticket, sale, transfer, inventory, return, initial, loss
            $table->decimal('unit_cost', 14, 4)->default(0); // USD
            $table->decimal('avg_cost_after', 14, 4)->default(0);
            $table->decimal('qty_after', 12, 2)->default(0); // stock total de l'article après le mouvement
            $table->nullableMorphs('source'); // projet, intervention, bon de commande, inventaire…
            $table->uuid('transfer_group')->nullable()->index();
            $table->json('serials')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('moved_at')->index();
            $table->timestamps();
        });

        Schema::create('stock_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->string('serial', 100)->unique(); // un numéro de série n'existe qu'une fois
            $table->foreignId('stock_location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 15)->default('in_stock'); // in_stock, out
            $table->foreignId('out_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('consumed', 12, 2)->default(0);
            $table->morphs('reservable'); // projet, intervention, commande boutique
            $table->string('status', 15)->default('active'); // active, consumed, released
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_item_supplier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_ref', 80)->nullable();
            $table->decimal('unit_price', 14, 4);
            $table->string('currency', 3)->default('USD');
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->boolean('preferred')->default(false);
            $table->timestamps();
            $table->unique(['stock_item_id', 'supplier_id']);
        });

        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique(); // DA-AAAA-NNNN
            $table->string('status', 15)->default('draft'); // draft, submitted, approved, rejected, ordered
            $table->string('reason')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->date('needed_by')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2);
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique(); // BC-AAAA-NNNN, attribué à l'émission
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('draft'); // draft, issued, partially_received, received, cancelled
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 14, 4)->nullable(); // CDF par USD, figé à l'émission
            $table->date('expected_on')->nullable(); // date de livraison promise
            $table->string('delivery_address')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('received_at')->nullable(); // réception complète
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 20)->default('u');
            $table->decimal('unit_price', 14, 4);
            $table->decimal('received_qty', 12, 2)->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique(); // REC-AAAA-NNNN
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_location_id')->constrained();
            $table->date('received_on');
            $table->string('delivery_note_ref')->nullable(); // bon de livraison du fournisseur
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 2);         // acceptée, entrée en stock
            $table->decimal('rejected_qty', 12, 2)->default(0); // refusée au contrôle
            $table->string('rejection_reason')->nullable();
            $table->json('serials')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique(); // INV-AAAA-NNNN
            $table->foreignId('stock_location_id')->constrained();
            $table->string('status', 15)->default('open'); // open, validated, cancelled
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('expected_qty', 12, 2);
            $table->decimal('counted_qty', 12, 2)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['stock_count_id', 'stock_item_id']);
        });

        Schema::table('ticket_materials', function (Blueprint $table) {
            $table->foreignId('stock_item_id')->nullable()->after('price_item_id')->constrained()->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('equipment_parts', function (Blueprint $table) {
            $table->foreignId('stock_item_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('equipment_parts', fn (Blueprint $table) => $table->dropConstrainedForeignId('stock_item_id'));
        Schema::table('ticket_materials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_movement_id');
            $table->dropConstrainedForeignId('stock_item_id');
        });
        foreach (['stock_count_lines', 'stock_counts', 'goods_receipt_items', 'goods_receipts', 'purchase_order_items', 'purchase_orders',
            'purchase_request_items', 'purchase_requests', 'stock_item_supplier', 'stock_reservations', 'stock_serials', 'stock_movements',
            'stock_levels', 'stock_items', 'stock_locations', 'warehouses', 'suppliers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
