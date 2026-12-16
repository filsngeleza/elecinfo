<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module M01 : gestion du contenu. Les champs JSON contiennent une valeur par langue ({"fr": "...", "en": "..."}).
 */
return new class extends Migration
{
    private function publishing(Blueprint $table): void
    {
        $table->string('status', 20)->default('draft')->index(); // draft, published
        $table->timestamp('publish_at')->nullable()->index();
        $table->timestamp('unpublish_at')->nullable();
        $table->json('seo_title')->nullable();
        $table->json('seo_description')->nullable();
    }

    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('key')->nullable()->unique(); // pages système : about, vision, legal, privacy, terms, maintenance-contracts
            $table->json('slug');
            $table->json('title');
            $table->json('intro')->nullable();
            $table->json('blocks')->nullable(); // éditeur par blocs (Filament Builder)
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $this->publishing($table);
            $table->boolean('needs_legal_review')->default(false);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 30)->unique();
            $table->json('slug');
            $table->json('title');
            $table->json('summary');
            $table->json('body')->nullable();
            $table->json('offers')->nullable();    // liste des prestations par langue
            $table->json('benefits')->nullable();
            $table->json('faq')->nullable();
            $table->string('icon', 40)->nullable();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $this->publishing($table);
            $table->timestamps();
        });

        Schema::create('post_categories', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->json('slug');
            $table->json('title');
            $table->json('excerpt')->nullable();
            $table->json('body')->nullable();
            $table->foreignId('post_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $this->publishing($table);
            $table->timestamps();
        });

        // Réalisations et projets : publication impossible sans accord écrit du client (règle M01).
        Schema::create('case_studies', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->default('realisation'); // realisation, projet
            $table->string('domain', 30)->index();
            $table->json('slug');
            $table->json('title');
            $table->json('summary')->nullable();
            $table->json('context')->nullable();
            $table->json('solution')->nullable();
            $table->json('results')->nullable();
            $table->string('location')->nullable();
            $table->date('completed_on')->nullable();
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->string('client_display_name')->nullable();
            $table->boolean('client_consent')->default(false);
            $table->string('consent_document_path')->nullable();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->json('gallery')->nullable();
            $this->publishing($table);
            $table->timestamps();
        });

        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 20)->default('partner'); // partner, supplier, brand
            $table->string('url')->nullable();
            $table->foreignId('logo_id')->nullable()->constrained('media')->nullOnDelete();
            $table->json('description')->nullable();
            $table->date('display_authorized_at')->nullable();
            $table->string('authorization_reference')->nullable();
            $table->boolean('is_visible')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->index();
            $table->string('author_name');
            $table->string('author_role')->nullable();
            $table->json('quote');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_visible')->default(false);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('topic', 30)->default('general');
            $table->json('question');
            $table->json('answer');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('menu', 20)->index(); // main, footer, legal
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->json('label');
            $table->string('route_name')->nullable();
            $table->json('route_params')->nullable();
            $table->string('url')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
        });

        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            $table->json('slug');
            $table->json('title');
            $table->json('body');
            $table->string('location')->default('Kinshasa');
            $table->string('contract_type', 30)->nullable();
            $table->date('closes_on')->nullable();
            $this->publishing($table);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 60)->nullable()->unique();
            $table->string('category', 40)->index(); // solaire, electricite, informatique, electronique, securite
            $table->string('brand')->nullable();
            $table->json('slug');
            $table->json('name');
            $table->json('description')->nullable();
            $table->json('specs')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->boolean('show_price')->default(false);
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('datasheet_path')->nullable();
            $this->publishing($table);
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('locale', 5)->default('fr');
            $table->timestamp('consented_at');
            $table->string('consent_ip', 45)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->string('token', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['newsletter_subscribers', 'products', 'job_offers', 'menu_items', 'faqs', 'testimonials', 'partners', 'case_studies', 'posts', 'post_categories', 'services', 'pages'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
