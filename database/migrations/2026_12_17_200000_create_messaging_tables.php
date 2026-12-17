<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Communication (M17) : journal des messages sortants, modèles SMS / WhatsApp par événement, opt-in WhatsApp,
 * rappels de rendez-vous, relances de paiement, jalons visibles du client, campagnes avec consentement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10); // email, sms, whatsapp
            $table->string('event', 40)->index();
            $table->string('recipient');
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('related');
            $table->text('body')->nullable();
            $table->string('status', 10); // sent, failed, skipped
            $table->string('provider_ref')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index(['channel', 'status', 'created_at']);
        });
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40)->unique();
            $table->string('label');
            $table->json('sms_body')->nullable(); // par langue, avec :variables
            $table->boolean('sms_enabled')->default(false);
            $table->string('whatsapp_template')->nullable(); // nom du modèle approuvé chez Meta
            $table->json('whatsapp_params')->nullable();    // ordre des variables {{1}}, {{2}}…
            $table->boolean('whatsapp_approved')->default(false);
            $table->boolean('whatsapp_enabled')->default(false);
            $table->timestamps();
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->timestamp('whatsapp_opt_in_at')->nullable();
            $table->string('whatsapp_opt_in_source', 40)->nullable();
        });
        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable();
        });
        Schema::table('project_milestones', function (Blueprint $table) {
            $table->boolean('visible_to_client')->default(false);
            $table->timestamp('client_notified_at')->nullable();
        });
        Schema::create('invoice_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step'); // jours après échéance
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['invoice_id', 'step']);
        });
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('channel', 10); // email, sms
            $table->string('audience', 15); // newsletter, clients, all
            $table->string('subject')->nullable();
            $table->text('body');
            $table->string('locale', 5)->default('fr');
            $table->string('status', 15)->default('draft'); // draft, sending, sent, cancelled
            $table->unsignedInteger('recipients_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('launched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('launched_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('address'); // e-mail ou téléphone
            $table->string('name')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('newsletter_subscriber_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10)->default('pending'); // pending, sent, skipped, failed
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'address']);
        });

        $now = now();
        $rows = [
            ['intervention_received', 'Demande d\'intervention reçue', 'ELECINFO : votre demande :reference est enregistrée. Un technicien vous rappelle rapidement.', 'ELECINFO: your request :reference is recorded. A technician will call you back shortly.', true],
            ['appointment_reminder', 'Rappel de rendez-vous (veille)', 'ELECINFO : rappel, intervention :reference prévue le :date à :time.', 'ELECINFO: reminder, visit :reference scheduled on :date at :time.', true],
            ['order_confirmed', 'Confirmation de commande', 'ELECINFO : commande :reference enregistrée, total :total. Facture envoyée par e-mail.', 'ELECINFO: order :reference recorded, total :total. Invoice sent by e-mail.', true],
            ['maintenance_due', 'Maintenance préventive à venir', 'ELECINFO : maintenance de :equipment prévue le :date (réf. :reference).', 'ELECINFO: maintenance of :equipment due on :date (ref. :reference).', true],
            ['payment_reminder', 'Relance de facture échue', 'ELECINFO : la facture :reference (:amount) est échue depuis le :date. Merci de la régler ou de nous contacter.', 'ELECINFO: invoice :reference (:amount) has been due since :date. Please pay it or contact us.', false],
            ['milestone_reached', 'Jalon de projet atteint', 'ELECINFO : projet :reference, étape « :milestone » atteinte.', 'ELECINFO: project :reference, milestone ":milestone" reached.', false],
        ];
        foreach ($rows as [$event, $label, $fr, $en, $sms]) {
            DB::table('message_templates')->insert(['event' => $event, 'label' => $label, 'sms_body' => json_encode(['fr' => $fr, 'en' => $en], JSON_UNESCAPED_UNICODE), 'sms_enabled' => $sms, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['campaign_recipients', 'campaigns', 'invoice_reminders', 'message_templates', 'outbound_messages'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('project_milestones', fn (Blueprint $t) => $t->dropColumn(['visible_to_client', 'client_notified_at']));
        Schema::table('tickets', fn (Blueprint $t) => $t->dropColumn('reminder_sent_at'));
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn(['whatsapp_opt_in_at', 'whatsapp_opt_in_source']));
    }
};
