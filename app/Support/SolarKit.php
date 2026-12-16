<?php

namespace App\Support;

/**
 * Désignation des installations solaires selon l'usage d'ELECINFO :
 * « Installation du générateur photovoltaïque 5KVA_10KWh_2,7KWc » (onduleur _ stockage _ puissance crête).
 */
class SolarKit
{
    public static function code(float $inverterKva, float $batteryKwh, float $peakKwc): string
    {
        $n = fn (float $v) => rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');

        return $n($inverterKva).'KVA_'.$n($batteryKwh).'KWh_'.$n($peakKwc).'KWc';
    }

    public static function designation(float $inverterKva, float $batteryKwh, float $peakKwc): string
    {
        return 'Installation du générateur photovoltaïque '.self::code($inverterKva, $batteryKwh, $peakKwc);
    }

    /** À partir du résultat du simulateur (SolarSizing::compute). */
    public static function fromResults(array $r): string
    {
        return self::designation((float) ($r['inverter_kva'] ?? 0), (float) ($r['battery_kwh'] ?? 0), ((float) ($r['installed_wp'] ?? 0)) / 1000);
    }

    /** Lit « 5KVA_10KWh_2,7KWc » dans un intitulé. Retourne null si absent. */
    public static function parse(string $text): ?array
    {
        if (! preg_match('/(\d+(?:[.,]\d+)?)KVA_(\d+(?:[.,]\d+)?)KWh_(\d+(?:[.,]\d+)?)KWc/i', $text, $m)) {
            return null;
        }
        $f = fn (string $v) => (float) str_replace(',', '.', $v);

        return ['inverter_kva' => $f($m[1]), 'battery_kwh' => $f($m[2]), 'peak_kwc' => $f($m[3])];
    }

    /** Production solaire moyenne estimée (kWh/jour) avec les hypothèses du simulateur. */
    public static function dailyProduction(float $peakKwc): float
    {
        return round($peakKwc * (float) settings('solar.peak_sun_hours', 4.5) * (1 - (float) settings('solar.losses', 0.25)), 1);
    }

    public const INSTALLATION_FEE = 'Frais d\'installation';
}
