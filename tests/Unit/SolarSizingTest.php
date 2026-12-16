<?php

namespace Tests\Unit;

use App\Services\SolarSizing;
use InvalidArgumentException;
use Tests\TestCase;

/** Dimensionnement solaire : formules vérifiées à la main sur un cas simple. */
class SolarSizingTest extends TestCase
{
    private function sizing(): SolarSizing
    {
        config([
            'elecinfo.solar.peak_sun_hours' => 4.5, 'elecinfo.solar.losses' => 0.25, 'elecinfo.solar.panel_wp' => 450,
            'elecinfo.solar.inverter_efficiency' => 0.92, 'elecinfo.solar.simultaneity' => 0.8, 'elecinfo.solar.surge_factor' => 1.25,
            'elecinfo.solar.price_per_wp' => null,
        ]);

        return app(SolarSizing::class);
    }

    public function test_reference_case(): void
    {
        $r = $this->sizing()->compute([
            ['name' => 'LED', 'watts' => 10, 'qty' => 10, 'hours_day' => 0, 'hours_night' => 5],
            ['name' => 'Réfrigérateur', 'watts' => 150, 'qty' => 1, 'hours_day' => 8, 'hours_night' => 8],
        ], 1.0, 48, 'lithium');

        $this->assertSame(2.9, $r['daily_kwh']);          // 500 + 2 × 1 200 Wh
        $this->assertSame(1.7, $r['night_kwh']);
        $this->assertEquals(859, $r['pv_wp']);            // 2 900 / (4,5 × 0,75)
        $this->assertSame(2, $r['panels']);
        $this->assertEquals(900, $r['installed_wp']);
        $this->assertSame(3.5, $r['battery_kwh']);         // 2 900 / (0,9 × 0,92)
        $this->assertSame(73, $r['battery_ah']);           // 3 502 Wh / 48 V
        $this->assertGreaterThanOrEqual(250, $r['inverter_kva'] * 800); // 250 W × 0,8 × 1,25
        $this->assertNull($r['budget'], 'Pas de budget tant que les prix ne sont pas renseignés.');
    }

    public function test_hours_are_capped_to_24_per_day(): void
    {
        $r = $this->sizing()->compute([['name' => 'Pompe', 'watts' => 100, 'qty' => 1, 'hours_day' => 20, 'hours_night' => 20]]);
        $this->assertSame(2.4, $r['daily_kwh']);
    }

    public function test_budget_appears_only_with_all_prices(): void
    {
        $s = $this->sizing();
        config(['elecinfo.solar.price_per_wp' => 1.0, 'elecinfo.solar.price_per_kwh_battery' => 400, 'elecinfo.solar.price_per_kva_inverter' => 200]);
        $r = app(SolarSizing::class)->compute([['name' => 'TV', 'watts' => 100, 'qty' => 1, 'hours_day' => 4, 'hours_night' => 4]]);
        $this->assertNotNull($r['budget']);
        $this->assertLessThan($r['budget']['max'], $r['budget']['min']);
    }

    public function test_rejects_unknown_voltage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->sizing()->compute([['name' => 'X', 'watts' => 1, 'qty' => 1, 'hours_day' => 1, 'hours_night' => 0]], 1, 36);
    }
}
