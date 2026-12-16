<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Pré-dimensionnement d'une installation solaire autonome ou hybride (exigences M10).
 *
 * Les résultats sont des estimations : ils doivent être validés par un ingénieur
 * ELECINFO après visite technique. La même formule est reproduite côté navigateur
 * (resources/js/solar.js) pour un affichage instantané ; le serveur fait foi.
 */
class SolarSizing
{
    public function __construct(private array $params = [])
    {
        $this->params = array_replace(config('elecinfo.solar'), app(SettingsRepository::class)->solarOverrides(), $params);
    }

    public function params(): array
    {
        return $this->params;
    }

    /**
     * @param  array<int, array{name:string, watts:float|int, qty:int, hours_day:float|int, hours_night:float|int}>  $appliances
     */
    public function compute(array $appliances, float $autonomyDays = 1.0, int $systemVoltage = 48, string $batteryType = 'lithium', ?int $panelWp = null): array
    {
        $p = $this->params;
        if (! isset($p['battery_types'][$batteryType])) {
            throw new InvalidArgumentException('Type de batterie inconnu.');
        }
        if (! in_array($systemVoltage, [12, 24, 48], true)) {
            throw new InvalidArgumentException('Tension système non prise en charge.');
        }
        $panelWp = $panelWp ?: (int) $p['panel_wp'];

        $dayWh = 0.0;
        $nightWh = 0.0;
        $connectedW = 0.0;
        $lines = [];
        foreach ($appliances as $a) {
            $w = max(0, (float) $a['watts']);
            $q = max(0, (int) $a['qty']);
            $hd = min(24, max(0, (float) ($a['hours_day'] ?? 0)));
            $hn = min(24 - $hd, max(0, (float) ($a['hours_night'] ?? 0)));
            $lineDay = $w * $q * $hd;
            $lineNight = $w * $q * $hn;
            $dayWh += $lineDay;
            $nightWh += $lineNight;
            $connectedW += $w * $q;
            $lines[] = ['name' => (string) $a['name'], 'watts' => $w, 'qty' => $q, 'hours_day' => $hd, 'hours_night' => $hn, 'wh' => round($lineDay + $lineNight)];
        }

        $dailyWh = $dayWh + $nightWh;
        $efficiency = 1 - (float) $p['losses'];

        // Puissance crête : énergie journalière / (heures d'ensoleillement équivalent × rendement global).
        $pvWp = $dailyWh > 0 ? $dailyWh / ((float) $p['peak_sun_hours'] * $efficiency) : 0;
        $panels = $pvWp > 0 ? (int) ceil($pvWp / $panelWp) : 0;
        $installedWp = $panels * $panelWp;

        // Batteries : au minimum la consommation de nuit, sinon l'autonomie demandée sans soleil.
        $dod = (float) $p['battery_types'][$batteryType]['dod'];
        $storageNeedWh = max($nightWh, $dailyWh * $autonomyDays);
        $batteryWh = $storageNeedWh > 0 ? $storageNeedWh / ($dod * (float) $p['inverter_efficiency']) : 0;
        $batteryAh = $batteryWh / $systemVoltage;

        // Onduleur : charge simultanée × marge de démarrage, arrondie à la taille commerciale supérieure.
        $peakW = $connectedW * (float) $p['simultaneity'] * (float) $p['surge_factor'];
        $inverterKva = 0;
        if ($peakW > 0) {
            $inverterKva = collect($p['inverter_sizes_kva'])->first(fn ($s) => $s * 1000 * 0.8 >= $peakW) ?? (float) ceil($peakW / 800);
        }

        $budget = null;
        if ($p['price_per_wp'] && $p['price_per_kwh_battery'] && $p['price_per_kva_inverter'] && $dailyWh > 0) {
            $base = $installedWp * $p['price_per_wp'] + ($batteryWh / 1000) * $p['price_per_kwh_battery'] + $inverterKva * $p['price_per_kva_inverter'];
            $budget = ['min' => round($base * 0.9, -1), 'max' => round($base * 1.25, -1), 'currency' => 'USD'];
        }

        return [
            'lines' => $lines,
            'daily_kwh' => round($dailyWh / 1000, 2),
            'day_kwh' => round($dayWh / 1000, 2),
            'night_kwh' => round($nightWh / 1000, 2),
            'connected_w' => round($connectedW),
            'peak_w' => round($peakW),
            'pv_wp' => round($pvWp),
            'panel_wp' => $panelWp,
            'panels' => $panels,
            'installed_wp' => $installedWp,
            'battery_type' => $batteryType,
            'battery_kwh' => round($batteryWh / 1000, 2),
            'battery_ah' => (int) ceil($batteryAh),
            'system_voltage' => $systemVoltage,
            'autonomy_days' => $autonomyDays,
            'inverter_kva' => $inverterKva,
            'budget' => $budget,
            'assumptions' => [
                'peak_sun_hours' => (float) $p['peak_sun_hours'],
                'losses' => (float) $p['losses'],
                'dod' => $dod,
                'inverter_efficiency' => (float) $p['inverter_efficiency'],
                'simultaneity' => (float) $p['simultaneity'],
                'surge_factor' => (float) $p['surge_factor'],
            ],
        ];
    }

    /** Appareils types proposés par défaut (valeurs modifiables par le visiteur). */
    public static function presets(): array
    {
        return [
            ['key' => 'led', 'fr' => 'Ampoule LED', 'en' => 'LED bulb', 'watts' => 10],
            ['key' => 'fan', 'fr' => 'Ventilateur', 'en' => 'Fan', 'watts' => 60],
            ['key' => 'tv', 'fr' => 'Téléviseur LED', 'en' => 'LED TV', 'watts' => 100],
            ['key' => 'fridge', 'fr' => 'Réfrigérateur', 'en' => 'Refrigerator', 'watts' => 150],
            ['key' => 'freezer', 'fr' => 'Congélateur', 'en' => 'Freezer', 'watts' => 200],
            ['key' => 'laptop', 'fr' => 'Ordinateur portable', 'en' => 'Laptop', 'watts' => 65],
            ['key' => 'desktop', 'fr' => 'Ordinateur de bureau', 'en' => 'Desktop computer', 'watts' => 200],
            ['key' => 'router', 'fr' => 'Routeur / box Internet', 'en' => 'Router / modem', 'watts' => 15],
            ['key' => 'printer', 'fr' => 'Imprimante', 'en' => 'Printer', 'watts' => 300],
            ['key' => 'pump', 'fr' => 'Pompe à eau', 'en' => 'Water pump', 'watts' => 750],
            ['key' => 'ac', 'fr' => 'Climatiseur 1 CV', 'en' => 'Air conditioner 1 HP', 'watts' => 900],
            ['key' => 'cctv', 'fr' => 'Caméras de surveillance (kit)', 'en' => 'CCTV kit', 'watts' => 40],
        ];
    }
}
