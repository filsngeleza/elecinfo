<?php

namespace Tests\Unit;

use App\Support\SolarKit;
use PHPUnit\Framework\TestCase;

class SolarKitTest extends TestCase
{
    public function test_designation_follows_elecinfo_wording(): void
    {
        $this->assertSame('Installation du générateur photovoltaïque 5KVA_10KWh_2,7KWc', SolarKit::designation(5, 10, 2.7));
        $this->assertSame('3,5KVA_7,5KWh_1,8KWc', SolarKit::code(3.5, 7.5, 1.8));
        $this->assertSame('Installation du générateur photovoltaïque 5KVA_10KWh_2,7KWc', SolarKit::fromResults(['inverter_kva' => 5, 'battery_kwh' => 10, 'installed_wp' => 2700]));
    }
}
