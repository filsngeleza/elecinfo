<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Models\SolarSimulation;
use App\Notifications\RequestReceived;
use App\Services\LeadService;
use App\Services\SolarSizing;
use App\Support\QuoteForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Simulateur et pré-dimensionnement solaire (M10). Le calcul serveur fait foi. */
class SimulatorController extends Controller
{
    public function show(SolarSizing $sizing): View
    {
        $l = app()->getLocale();
        $p = $sizing->params();

        return view('site.simulator', [
            'demoPrices' => \App\Support\DemoContent::solarPricesActive(),
            'presets' => collect(SolarSizing::presets())->map(fn ($a) => ['key' => $a['key'], 'name' => $a[$l], 'watts' => $a['watts']])->all(),
            'params' => [
                'peak_sun_hours' => (float) $p['peak_sun_hours'],
                'losses' => (float) $p['losses'],
                'inverter_efficiency' => (float) $p['inverter_efficiency'],
                'surge_factor' => (float) $p['surge_factor'],
                'simultaneity' => (float) $p['simultaneity'],
                'panel_wp' => (int) $p['panel_wp'],
                'battery_types' => collect($p['battery_types'])->map(fn ($b) => ['dod' => $b['dod'], 'label' => $b['label'][$l]])->all(),
                'inverter_sizes_kva' => $p['inverter_sizes_kva'],
                'prices' => $p['price_per_wp'] && $p['price_per_kwh_battery'] && $p['price_per_kva_inverter']
                    ? ['wp' => (float) $p['price_per_wp'], 'kwh' => (float) $p['price_per_kwh_battery'], 'kva' => (float) $p['price_per_kva_inverter']] : null,
            ],
        ]);
    }

    public function compute(Request $request, SolarSizing $sizing): JsonResponse
    {
        $in = $this->validateInputs($request);

        return response()->json($sizing->compute($in['appliances'], (float) $in['autonomy_days'], (int) $in['system_voltage'], $in['battery_type'], $in['panel_wp'] ?? null));
    }

    public function requestQuote(Request $request, SolarSizing $sizing, LeadService $leads): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return redirect()->to(lroute('thanks'));
        }
        $in = $this->validateInputs($request);
        $contact = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:160'],
            'phone' => ['required', 'string', 'regex:/^[+0-9\s().-]{8,20}$/'],
            'commune' => ['nullable', Rule::in([...QuoteForm::COMMUNES, 'Autre'])],
            'building_type' => ['nullable', Rule::in(array_keys(QuoteForm::buildingTypes()))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'privacy' => ['accepted'],
        ], [], ['name' => __('nom'), 'phone' => __('téléphone'), 'privacy' => __('politique de confidentialité')]);

        $results = $sizing->compute($in['appliances'], (float) $in['autonomy_days'], (int) $in['system_voltage'], $in['battery_type'], $in['panel_wp'] ?? null);

        $qr = DB::transaction(function () use ($request, $in, $contact, $results, $leads) {
            $client = $leads->findOrCreateClient([...$contact, 'locale' => app()->getLocale()], 'simulator', $request->user());
            $sim = SolarSimulation::query()->create(['client_id' => $client->id, 'inputs' => $in, 'results' => $results, 'locale' => app()->getLocale()]);
            $summary = sprintf('Simulation solaire : %s kWh/jour, %s Wc (%d panneaux de %d Wc), batteries %s kWh (%s, %d V), onduleur %s kVA, autonomie %s jour(s).',
                $results['daily_kwh'], $results['pv_wp'], $results['panels'], $results['panel_wp'], $results['battery_kwh'], $in['battery_type'], $results['system_voltage'], $results['inverter_kva'], $results['autonomy_days']);
            $qr = QuoteRequest::query()->create([
                'reference' => Sequence::next('quote_request', 'DMD'),
                'client_id' => $client->id,
                'user_id' => $request->user()?->id,
                'domain' => 'solaire',
                'source' => 'simulator',
                'answers' => array_filter(['building_type' => $contact['building_type'] ?? null]),
                'description' => trim($summary."\n\n".($contact['notes'] ?? '')),
                'commune' => $contact['commune'] ?? null,
                'preferred_contact' => 'phone',
                'simulation_id' => $sim->id,
                'locale' => app()->getLocale(),
                'ip' => $request->ip(),
            ]);
            $leads->logInteraction($client, 'Simulation solaire transmise ('.$qr->reference.')', $summary, $qr);

            return $qr;
        });

        $leads->alertStaff('quote_requests.manage', 'Simulation solaire transmise '.$qr->reference, $qr->client->name.' · '.$results['daily_kwh'].' kWh/j', url('/admin/quote-requests/'.$qr->id));
        if ($qr->client->email) {
            Notification::route('mail', $qr->client->email)->notify(new RequestReceived('quote', $qr->reference, app()->getLocale()));
        }

        return redirect()->to(lroute('thanks'))->with('thanks', ['kind' => 'quote', 'reference' => $qr->reference]);
    }

    private function validateInputs(Request $request): array
    {
        return $request->validate([
            'appliances' => ['required', 'array', 'min:1', 'max:40'],
            'appliances.*.name' => ['required', 'string', 'max:80'],
            'appliances.*.watts' => ['required', 'numeric', 'min:1', 'max:20000'],
            'appliances.*.qty' => ['required', 'integer', 'min:1', 'max:500'],
            'appliances.*.hours_day' => ['required', 'numeric', 'min:0', 'max:24'],
            'appliances.*.hours_night' => ['required', 'numeric', 'min:0', 'max:24'],
            'autonomy_days' => ['required', 'numeric', Rule::in([0, 0.5, 1, 1.5, 2, 3])],
            'system_voltage' => ['required', 'integer', Rule::in([12, 24, 48])],
            'battery_type' => ['required', Rule::in(array_keys(config('elecinfo.solar.battery_types')))],
            'panel_wp' => ['nullable', 'integer', 'min:100', 'max:800'],
        ]);
    }
}
