<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\SolarSizing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** API publique v1 (future application mobile) : informations de l'entreprise, services, simulateur. */
class PublicApiController extends Controller
{
    public function company(): JsonResponse
    {
        $c = company();

        return response()->json(['data' => [
            'name' => $c['name'], 'address' => $c['address'], 'city' => $c['city'], 'phones' => $c['phones'],
            'whatsapp' => $c['whatsapp'], 'email' => $c['email'], 'website' => $c['website'],
            'domains' => collect(config('elecinfo.domains'))->map(fn ($d, $k) => ['key' => $k, 'label' => $d[app()->getLocale()] ?? $d['fr']])->values(),
        ]]);
    }

    public function services(): JsonResponse
    {
        $l = app()->getLocale();

        return response()->json(['data' => Service::query()->published()->orderBy('position')->get()->map(fn (Service $s) => [
            'domain' => $s->domain,
            'slug' => $s->tr('slug', $l),
            'title' => $s->tr('title', $l),
            'summary' => $s->tr('summary', $l),
            'url' => route($l.'.services.show', ['slug' => $s->tr('slug', $l)]),
        ])]);
    }

    public function simulate(Request $request, SolarSizing $sizing): JsonResponse
    {
        $in = $request->validate([
            'appliances' => ['required', 'array', 'min:1', 'max:40'],
            'appliances.*.name' => ['required', 'string', 'max:80'],
            'appliances.*.watts' => ['required', 'numeric', 'min:1', 'max:20000'],
            'appliances.*.qty' => ['required', 'integer', 'min:1', 'max:500'],
            'appliances.*.hours_day' => ['required', 'numeric', 'min:0', 'max:24'],
            'appliances.*.hours_night' => ['required', 'numeric', 'min:0', 'max:24'],
            'autonomy_days' => ['required', 'numeric', Rule::in([0, 0.5, 1, 1.5, 2, 3])],
            'system_voltage' => ['required', 'integer', Rule::in([12, 24, 48])],
            'battery_type' => ['required', Rule::in(array_keys(config('elecinfo.solar.battery_types')))],
        ]);

        return response()->json(['data' => $sizing->compute($in['appliances'], (float) $in['autonomy_days'], (int) $in['system_voltage'], $in['battery_type'])]);
    }
}
