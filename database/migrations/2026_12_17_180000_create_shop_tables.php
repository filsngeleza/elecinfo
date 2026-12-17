<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Boutique en ligne (M06) : arborescence des catégories, caractéristiques filtrables, galerie et documents,
 * promotions, paniers persistants, commandes, zones de livraison, codes de réduction, garanties, avis modérés,
 * retours, grilles de prix professionnelles, validation interne des comptes entreprise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('shop_categories')->nullOnDelete();
            $table->json('slug');
            $table->json('name');
            $table->json('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('product_shop_category', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'shop_category_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->json('features')->nullable();             // caractéristiques structurées filtrables : puissance, tension, capacité…
            $table->string('out_of_stock_mode', 15)->default('backorder'); // backorder (« sur commande ») ou unavailable
            $table->boolean('orderable')->default(false);     // commandable en ligne (prix affiché en USD requis)
            $table->decimal('promo_price', 12, 2)->nullable();
            $table->timestamp('promo_starts_at')->nullable();
            $table->timestamp('promo_ends_at')->nullable();
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->text('search_index')->nullable();
        });

        Schema::create('product_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // image, document
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('path')->nullable(); // document public (notice, certificat)
            $table->json('title')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('communes')->nullable();
            $table->decimal('fee', 10, 2)->default(0); // USD
            $table->unsignedSmallInteger('delay_days')->default(1);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('type', 10); // percent, fixed
            $table->decimal('value', 10, 2);
            $table->decimal('max_discount', 10, 2)->nullable(); // plafond de la réduction
            $table->decimal('min_order', 10, 2)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete(); // grille d'un client…
            $table->string('segment', 40)->nullable();                                   // …ou d'un segment de clients
            $table->decimal('discount_pct', 5, 2)->nullable(); // remise générale de la grille
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2); // prix négocié HT, USD
            $table->timestamps();
            $table->unique(['price_list_id', 'product_id']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('requires_order_approval')->default(false); // compte entreprise : commandes validées par un responsable
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_approve_orders')->default(false);
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 64)->nullable()->unique(); // panier d'un visiteur (session)
            $table->string('discount_code', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['cart_id', 'product_id']);
        });

        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique(); // CMD-AAAA-NNNN
            $table->foreignId('client_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // acheteur
            $table->string('status', 20)->index(); // pending_approval, awaiting_payment, paid, preparing, shipped, ready, delivered, cancelled
            $table->string('fulfilment', 10); // delivery, pickup
            $table->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('delivery_address')->nullable();
            $table->string('delivery_commune', 80)->nullable();
            $table->string('contact_phone', 40);
            $table->string('payment_method', 20); // online, offline
            $table->string('currency', 3)->default('USD');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->foreignId('discount_code_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('notes')->nullable();
            $table->string('locale', 5)->default('fr');
            $table->timestamps();
        });

        Schema::create('shop_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 14, 2);
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->json('serials')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_order_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('product_warranties', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique(); // GAR-AAAA-NNNN
            $table->foreignId('shop_order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial', 100)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_order_id')->constrained()->cascadeOnDelete(); // achat vérifié
            $table->unsignedTinyInteger('rating');
            $table->string('title')->nullable();
            $table->text('body');
            $table->string('status', 10)->default('pending'); // pending, approved, rejected
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('moderation_note')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'user_id']);
        });

        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique(); // RET-AAAA-NNNN
            $table->foreignId('shop_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason');
            $table->string('status', 15)->default('requested'); // requested, accepted, rejected
            $table->decimal('amount', 14, 2)->default(0);
            $table->foreignId('credit_note_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
        });

        Schema::create('return_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });

        // Catégories de premier niveau : les domaines d'ELECINFO déjà utilisés par le catalogue.
        $now = now();
        $top = [
            'solaire' => ['Solaire et stockage', 'Solar and storage', 'solaire', 'solar'],
            'electricite' => ['Matériel électrique', 'Electrical equipment', 'electricite', 'electrical'],
            'informatique' => ['Informatique et réseaux', 'IT and networks', 'informatique', 'it-networks'],
            'electronique' => ['Composants électroniques', 'Electronic components', 'electronique', 'electronics'],
            'securite' => ['Sécurité électronique', 'Electronic security', 'securite', 'security'],
        ];
        $i = 0;
        foreach ($top as $key => [$fr, $en, $sfr, $sen]) {
            $id = DB::table('shop_categories')->insertGetId([
                'name' => json_encode(['fr' => $fr, 'en' => $en]), 'slug' => json_encode(['fr' => $sfr, 'en' => $sen]),
                'position' => ++$i, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (DB::table('products')->where('category', $key)->pluck('id') as $pid) {
                DB::table('product_shop_category')->insert(['product_id' => $pid, 'shop_category_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        foreach (['return_request_items', 'return_requests', 'product_reviews', 'product_warranties', 'shop_order_events', 'shop_order_items', 'shop_orders',
            'cart_items', 'carts', 'price_list_items', 'price_lists', 'discount_codes', 'delivery_zones', 'product_files', 'product_shop_category', 'shop_categories'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('can_approve_orders'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('requires_order_approval'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['features', 'out_of_stock_mode', 'orderable', 'promo_price', 'promo_starts_at', 'promo_ends_at', 'warranty_months', 'search_index']));
    }
};
