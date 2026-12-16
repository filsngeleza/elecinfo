<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Contrôles de santé du site, exécutés à la demande (pas de processus permanent sur OVH Pro).
 * Chaque contrôle renvoie un état « ok », « warning » ou « fail ». Seuls la base de données et le stockage
 * sont critiques : leur échec rend le site indisponible (HTTP 503 sur /sante).
 */
class SiteHealth
{
    public const CRITICAL = ['database', 'storage'];

    /** @return array<string, array{status: string, label: string, detail: string}> */
    public function checks(): array
    {
        return [
            'database' => $this->database(),
            'cache' => $this->cache(),
            'storage' => $this->storage(),
            'disk' => $this->disk(),
            'errors' => $this->recentErrors(),
            'mail' => $this->mail(),
            'config' => $this->config(),
        ];
    }

    /** État global : fail si un contrôle critique échoue, warning si un autre contrôle n'est pas ok. */
    public function overall(array $checks): string
    {
        foreach (self::CRITICAL as $k) {
            if (($checks[$k]['status'] ?? 'fail') === 'fail') {
                return 'fail';
            }
        }

        return collect($checks)->contains(fn ($c) => $c['status'] !== 'ok') ? 'warning' : 'ok';
    }

    private function database(): array
    {
        try {
            $t = microtime(true);
            DB::select('select 1');
            $ms = (int) round((microtime(true) - $t) * 1000);

            return $this->result($ms > 500 ? 'warning' : 'ok', 'Base de données', 'Réponse en '.$ms.' ms');
        } catch (\Throwable $e) {
            return $this->result('fail', 'Base de données', 'Connexion impossible : '.Str::limit($e->getMessage(), 120));
        }
    }

    private function cache(): array
    {
        try {
            $key = 'health:'.Str::random(8);
            Cache::put($key, 'ok', 10);
            $ok = Cache::get($key) === 'ok';
            Cache::forget($key);

            return $this->result($ok ? 'ok' : 'fail', 'Cache', $ok ? 'Lecture et écriture possibles ('.config('cache.default').')' : 'La valeur écrite n\'a pas été relue');
        } catch (\Throwable $e) {
            return $this->result('fail', 'Cache', Str::limit($e->getMessage(), 120));
        }
    }

    private function storage(): array
    {
        $dirs = ['storage/app' => storage_path('app'), 'storage/logs' => storage_path('logs'), 'storage/framework/views' => storage_path('framework/views')];
        $bad = array_keys(array_filter($dirs, fn ($d) => ! is_dir($d) || ! is_writable($d)));

        return $bad
            ? $this->result('fail', 'Stockage des fichiers', 'Dossiers non accessibles en écriture : '.implode(', ', $bad))
            : $this->result('ok', 'Stockage des fichiers', 'Dossiers de fichiers et de journaux accessibles en écriture');
    }

    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if (! $free || ! $total) {
            return $this->result('ok', 'Espace disque', 'Non mesurable sur cet hébergement : consulter l\'espace utilisé dans la console OVHcloud');
        }
        $pct = $free / $total * 100;

        return $this->result($pct < 10 ? 'warning' : 'ok', 'Espace disque', sprintf('%s libres sur %s (%d %%)', $this->bytes($free), $this->bytes($total), round($pct)));
    }

    private function recentErrors(): array
    {
        $n = count($this->errorEntries(hours: 24, limit: 500));

        return $this->result($n === 0 ? 'ok' : ($n > 20 ? 'fail' : 'warning'), 'Erreurs des dernières 24 h', $n === 0 ? 'Aucune erreur enregistrée' : $n.' erreur(s) dans le journal');
    }

    private function mail(): array
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            return $this->result(app()->isProduction() ? 'warning' : 'ok', 'Envoi des e-mails', 'Les e-mails sont écrits dans le journal au lieu d\'être envoyés (MAIL_MAILER='.$mailer.')');
        }

        return $this->result('ok', 'Envoi des e-mails', 'Envoi par '.$mailer.' via '.(config('mail.mailers.'.$mailer.'.host') ?: 'le serveur configuré'));
    }

    private function config(): array
    {
        $issues = [];
        if (! config('app.key')) {
            $issues[] = 'clé d\'application absente';
        }
        if (app()->isProduction() && config('app.debug')) {
            $issues[] = 'mode débogage actif en production';
        }
        if (app()->isProduction() && ! str_starts_with((string) config('app.url'), 'https://')) {
            $issues[] = 'APP_URL n\'est pas en HTTPS';
        }

        return $issues
            ? $this->result('fail', 'Configuration', ucfirst(implode(' ; ', $issues)))
            : $this->result('ok', 'Configuration', 'PHP '.PHP_VERSION.', Laravel '.app()->version().', environnement '.app()->environment());
    }

    /**
     * Dernières erreurs du journal (niveau ERROR et au-delà), du plus récent au plus ancien.
     * Seule la première ligne de chaque entrée est gardée, sans la trace complète.
     *
     * @return list<array{time: string, level: string, message: string}>
     */
    public function errorEntries(int $hours = 168, int $limit = 30): array
    {
        $since = now()->subHours($hours);
        $files = collect(glob(storage_path('logs/laravel*.log')) ?: [])
            ->filter(fn ($f) => @filemtime($f) >= $since->getTimestamp())
            ->sortByDesc(fn ($f) => filemtime($f));

        $out = [];
        foreach ($files as $file) {
            $lines = $this->tail($file, 2_000_000);
            foreach (array_reverse($lines) as $line) {
                if (! preg_match('/^\[(\d{4}-\d{2}-\d{2}[ T][\d:.+\-]+)\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/', $line, $m)) {
                    continue;
                }
                try {
                    $at = Carbon::parse($m[1]);
                } catch (\Throwable) {
                    continue;
                }
                if ($at->lt($since)) {
                    continue;
                }
                $out[] = ['time' => $at->toDateTimeString(), 'level' => $m[2], 'message' => Str::limit($m[3], 300)];
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /** Lit au plus $bytes octets à la fin du fichier (les journaux peuvent être volumineux). */
    private function tail(string $file, int $bytes): array
    {
        $size = @filesize($file) ?: 0;
        $h = @fopen($file, 'r');
        if (! $h) {
            return [];
        }
        if ($size > $bytes) {
            fseek($h, -$bytes, SEEK_END);
            fgets($h); // ligne coupée
        }
        $lines = [];
        while (($l = fgets($h)) !== false) {
            $lines[] = rtrim($l, "\r\n");
        }
        fclose($h);

        return $lines;
    }

    private function bytes(float $b): string
    {
        $u = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $i = 0;
        while ($b >= 1024 && $i < 4) {
            $b /= 1024;
            $i++;
        }

        return number_format($b, $i ? 1 : 0, ',', ' ').' '.$u[$i];
    }

    private function result(string $status, string $label, string $detail): array
    {
        return ['status' => $status, 'label' => $label, 'detail' => $detail];
    }
}
