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

    public const INSTALLATION_FEE = 'Frais d\'installation';
}
