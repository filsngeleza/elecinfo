<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Opportunity;
use App\Models\PriceItem;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Models\User;
use App\Services\QuoteService;
use App\Services\TicketService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Données de DÉMONSTRATION pour le développement et la recette. Jamais en production.
 * Tout est préfixé « [DÉMO] » et les adresses e-mail sont en @demo.invalid (domaine réservé, aucun envoi possible).
 * Aucun client, partenaire ou témoignage réel n'est inventé ; les prix sont fictifs et marqués comme tels.
 * Les comptes de démonstration utilisent le mot de passe DEMO_PASSWORD du fichier .env (sinon aléatoire).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $password = env('DEMO_PASSWORD') ?: Str::password(24);
        $staff = [];
        foreach (['responsable_commercial', 'commercial', 'responsable_technique', 'technicien', 'editeur_contenu', 'agent_service_client', 'responsable_financier'] as $role) {
            $u = User::query()->firstOrCreate(['email' => str_replace('_', '.', $role).'@demo.invalid'], [
                'name' => '[DÉMO] '.\App\Support\Rbac::ROLES[$role],
                'password' => $password,
                'is_staff' => true,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
            $u->syncRoles([$role]);
            $staff[$role] = $u;
        }

        $items = [
            ['DEMO-PV-450', 'solaire', '[DÉMO] Panneau photovoltaïque 450 Wc (prix fictif)', 'u', 150],
            ['DEMO-BAT-5K', 'solaire', '[DÉMO] Batterie lithium 5 kWh (prix fictif)', 'u', 1200],
            ['DEMO-OND-5K', 'solaire', '[DÉMO] Onduleur hybride 5 kVA (prix fictif)', 'u', 900],
            ['DEMO-MO-H', 'electricite', '[DÉMO] Main-d\'œuvre électricien (prix fictif)', 'h', 15],
            ['DEMO-INST-PV', 'solaire', '[DÉMO] Frais d\'installation (prix fictif)', 'forfait', 350],
            ['DEMO-CAB-RJ45', 'informatique', '[DÉMO] Point réseau RJ45 posé (prix fictif)', 'u', 35],
        ];
        foreach ($items as [$code, $domain, $name, $unit, $price]) {
            PriceItem::query()->updateOrCreate(['code' => $code], compact('domain', 'name', 'unit') + ['unit_price' => $price, 'currency' => 'USD', 'is_active' => true]);
        }

        $commercial = $staff['commercial'];
        $clientA = Client::query()->firstOrCreate(['email' => 'client.particulier@demo.invalid'], [
            'type' => 'individual', 'status' => 'prospect', 'name' => '[DÉMO] Client particulier', 'phone' => '+243000000001',
            'commune' => 'Kalamu', 'source' => 'web', 'owner_id' => $commercial->id, 'domains' => ['solaire'],
        ]);
        $clientB = Client::query()->firstOrCreate(['email' => 'client.entreprise@demo.invalid'], [
            'type' => 'company', 'status' => 'client', 'name' => '[DÉMO] Entreprise cliente', 'phone' => '+243000000002',
            'commune' => 'Gombe', 'source' => 'phone', 'owner_id' => $staff['responsable_commercial']->id, 'domains' => ['informatique', 'maintenance'],
        ]);
        $clientB->sites()->firstOrCreate(['name' => '[DÉMO] Siège'], ['address' => 'Adresse fictive', 'commune' => 'Gombe']);

        if (! QuoteRequest::query()->where('client_id', $clientA->id)->exists()) {
            $request = QuoteRequest::query()->create([
                'reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $clientA->id, 'domain' => 'solaire', 'source' => 'web', 'status' => 'new',
                'description' => '[DÉMO] Besoin d\'un kit solaire pour une maison : éclairage, réfrigérateur, télévision, ventilateurs.',
                'answers' => ['building_type' => 'house'], 'commune' => 'Kalamu', 'timeline' => 'month',
            ]);
            $opp = Opportunity::query()->create(['client_id' => $clientA->id, 'title' => '[DÉMO] Kit solaire maison', 'domain' => 'solaire', 'stage' => 'qualified', 'probability' => 25, 'amount' => 4000, 'owner_id' => $commercial->id, 'quote_request_id' => $request->id]);
            $quote = Quote::query()->create([
                'group_uuid' => (string) Str::uuid(), 'client_id' => $clientA->id, 'quote_request_id' => $request->id, 'opportunity_id' => $opp->id,
                'title' => '[DÉMO] '.\App\Support\SolarKit::designation(5, 10, 2.7), 'currency' => 'USD', 'tax_rate' => (float) settings('vat_rate', 0), 'created_by' => $commercial->id,
            ]);
            foreach ([['DEMO-PV-450', 6], ['DEMO-BAT-5K', 2], ['DEMO-OND-5K', 1], ['DEMO-INST-PV', 1]] as $pos => [$code, $qty]) {
                $p = PriceItem::query()->where('code', $code)->first();
                $quote->items()->create(['price_item_id' => $p->id, 'description' => $p->name, 'quantity' => $qty, 'unit' => $p->unit, 'unit_price' => $p->unit_price, 'position' => $pos]);
            }
            app(QuoteService::class)->recalculate($quote);
        }

        if (! $clientB->tickets()->exists()) {
            $ticket = app(TicketService::class)->create([
                'client_id' => $clientB->id, 'domain' => 'informatique', 'type' => 'corrective', 'priority' => 'high',
                'title' => '[DÉMO] Coupure du réseau informatique au 1er étage', 'description' => '[DÉMO] Les postes du 1er étage n\'ont plus accès au réseau depuis ce matin.',
                'commune' => 'Gombe', 'source' => 'phone',
            ], $staff['agent_service_client']);
            app(TicketService::class)->assign($ticket, [$staff['technicien']->id], $staff['responsable_technique']);
        }

        $this->command?->info('Données [DÉMO] chargées. Comptes : <rôle>@demo.invalid'.(env('DEMO_PASSWORD') ? ' (mot de passe DEMO_PASSWORD).' : ' (mot de passe aléatoire : définissez DEMO_PASSWORD pour vous connecter).'));
    }
}
