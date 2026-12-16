<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Paramètres modifiables dans le back-office (coordonnées, hypothèses du simulateur, seuils).
 * Valeur en base > valeur de config/elecinfo.php.
 */
class SettingsRepository
{
    private ?array $cache = null;

    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        try {
            if (! Schema::hasTable('settings')) {
                return $this->cache = [];
            }
            return $this->cache = Cache::remember('settings.all', 600, fn () => Setting::query()->pluck('value', 'key')->all());
        } catch (Throwable) {
            return $this->cache = [];
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        if (array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '') {
            return $all[$key];
        }
        $value = Arr::get(config('elecinfo'), $key, $default);
        // Groupe de paramètres (ex. « warranties ») : chaque sous-clé enregistrée en base remplace la valeur par défaut.
        if (is_array($value) && Arr::isAssoc($value)) {
            foreach ($value as $sub => $v) {
                $stored = $all[$key.'.'.$sub] ?? null;
                if ($stored !== null && $stored !== '') {
                    $value[$sub] = $stored;
                }
            }
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget('settings.all');
        $this->cache = null;
    }

    public function solarOverrides(): array
    {
        $out = [];
        foreach (['peak_sun_hours', 'losses', 'panel_wp', 'simultaneity', 'surge_factor', 'price_per_wp', 'price_per_kwh_battery', 'price_per_kva_inverter'] as $k) {
            $v = $this->all()['solar.'.$k] ?? null;
            if ($v !== null && $v !== '') {
                $out[$k] = is_numeric($v) ? $v + 0 : $v;
            }
        }
        return $out;
    }

    /** Coordonnées de l'entreprise, fusionnées avec les valeurs du back-office. */
    public function company(): array
    {
        $c = config('elecinfo.company');
        foreach (['address', 'city', 'email', 'email_alt', 'whatsapp', 'rccm', 'id_nat', 'nif'] as $k) {
            $v = $this->all()['company.'.$k] ?? null;
            if ($v !== null && $v !== '') {
                $c[$k] = $v;
            }
        }
        $phones = $this->all()['company.phones'] ?? null;
        if (is_array($phones) && $phones) {
            $c['phones'] = array_values(array_filter($phones));
        }
        return $c;
    }
}
