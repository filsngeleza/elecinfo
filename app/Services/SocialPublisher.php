<?php

namespace App\Services;

use App\Models\CaseStudy;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialPost;
use App\Social\FacebookPage;
use App\Social\InstagramBusiness;
use App\Social\LinkedInPage;
use App\Social\SocialContent;
use App\Social\SocialNetwork;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Diffusion automatique sur les réseaux sociaux des articles et réalisations publiés sur le site.
 *
 * - À l'enregistrement d'un contenu « Publié » (case « Diffuser sur les réseaux sociaux » cochée), une ligne
 *   « en attente » est créée pour chaque réseau actif. Rien n'est créé pour les contenus déjà publiés avant
 *   l'activation d'un réseau : pas de rafale de publications anciennes.
 * - Les lignes en attente sont envoyées dès que le contenu est visible sur le site : juste après l'enregistrement
 *   (après la réponse, sans ralentir le back-office) ou, pour une publication programmée, lors d'une visite du site
 *   (au plus toutes les 5 minutes) ou de la tâche planifiée horaire. Pas de processus permanent (OVH Pro).
 * - Un contenu n'est jamais publié deux fois sur le même réseau ; les modifications ultérieures ne sont pas republiées.
 * - Les exemples fictifs de démonstration ([DÉMO]) ne sont jamais diffusés.
 */
class SocialPublisher
{
    public const TICK_SECONDS = 300;

    /** @var array<string, SocialNetwork>|null */
    private ?array $networks = null;

    public function __construct(private SettingsRepository $settings) {}

    /** @return array<string, SocialNetwork> tous les réseaux pris en charge */
    public function networks(): array
    {
        return $this->networks ??= collect([app(FacebookPage::class), app(InstagramBusiness::class), app(LinkedInPage::class)])
            ->keyBy(fn (SocialNetwork $n) => $n->key())->all();
    }

    /** Réseaux configurés dans le .env et non suspendus dans le back-office. */
    public function activeNetworks(): array
    {
        return array_filter($this->networks(), fn (SocialNetwork $n) => $n->configured() && $this->isEnabled($n->key()));
    }

    public function isEnabled(string $network): bool
    {
        return ($this->settings->all()['social.'.$network] ?? true) !== false;
    }

    /** @return list<string> */
    public function hashtags(): array
    {
        $raw = (string) ($this->settings->all()['social.hashtags'] ?? '');

        return collect(preg_split('/[\s,;]+/u', $raw))->map(fn ($h) => preg_replace('/[^\p{L}\p{N}_]/u', '', ltrim($h, '#')))
            ->filter()->unique()->take(10)->values()->all();
    }

    public function locale(): string
    {
        $l = $this->settings->all()['social.locale'] ?? 'fr';

        return array_key_exists($l, config('elecinfo.locales')) ? $l : 'fr';
    }

    public static function shareable(Model $model): bool
    {
        return ($model instanceof Post || $model instanceof CaseStudy) && ! $model->is_demo && $model->share_on_social !== false;
    }

    /** Appelé à chaque enregistrement d'un article ou d'une réalisation. */
    public function plan(Model $model): void
    {
        if (! self::shareable($model)) {
            $model->socialPosts()->where('status', 'pending')->delete();

            return;
        }
        if ($model->status !== 'published') {
            return;
        }
        $created = false;
        foreach ($this->activeNetworks() as $key => $network) {
            $row = $model->socialPosts()->firstOrCreate(['network' => $key], ['status' => 'pending']);
            $created = $created || $row->wasRecentlyCreated;
        }
        if ($created) {
            Cache::put('social.nudge', true, 3600);
        }
    }

    /** Lors d'une requête : traite les publications en attente si besoin (après la réponse). */
    public function tickIfDue(): void
    {
        if (Cache::pull('social.nudge') || Cache::add('social.tick', now()->toIso8601String(), self::TICK_SECONDS)) {
            try {
                $this->run();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array{sent: int, failed: int, skipped: int} */
    public function run(): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $lock = Cache::lock('social.run', 300);
        if (! $lock->get()) {
            return $out;
        }
        try {
            $rows = SocialPost::query()
                ->where(fn ($q) => $q->where('status', 'pending')
                    ->orWhere(fn ($q) => $q->where('status', 'failed')->where('attempts', '<', (int) config('social.max_attempts', 3))
                        ->where('updated_at', '<=', now()->subMinutes(15))))
                ->orderBy('id')->limit(20)->get();
            foreach ($rows as $row) {
                $result = $this->process($row);
                if ($result !== null) {
                    $out[$result]++;
                }
            }
        } finally {
            $lock->release();
        }

        return $out;
    }

    /** Envoie une diffusion si son contenu est visible sur le site. Renvoie le nouveau statut, ou null si rien n'a changé. */
    public function process(SocialPost $row): ?string
    {
        $model = $row->loadMissing('shareable')->shareable;
        if (! $model) {
            $row->delete();

            return null;
        }
        if (! self::shareable($model)) {
            return $this->mark($row, 'skipped', 'Diffusion désactivée pour ce contenu.');
        }
        if ($model->unpublish_at !== null && $model->unpublish_at <= now()) {
            return $this->mark($row, 'skipped', 'Contenu retiré du site avant sa diffusion.');
        }
        if (! $model->isPublished()) {
            return null; // brouillon ou publication programmée : on attend.
        }
        $network = $this->networks()[$row->network] ?? null;
        if (! $network || ! $network->configured()) {
            return $this->mark($row, 'skipped', 'Réseau non configuré.');
        }
        if (! $this->isEnabled($row->network)) {
            return null; // suspendu dans le back-office : reprend à la réactivation.
        }

        $row->increment('attempts');
        try {
            $content = $this->contentFor($model, $network->requiresImage());
            if ($network->requiresImage() && ! $content->imageUrl) {
                return $this->mark($row, 'skipped', 'Pas d\'image : Instagram n\'accepte que les publications avec photo.');
            }
            $res = $network->publish($content);
            $row->forceFill(['status' => 'sent', 'external_id' => $res['id'], 'external_url' => $res['url'], 'error' => null, 'sent_at' => now()])->save();
            Audit::log('social.published', $model, ['network' => $row->network, 'id' => $res['id']]);

            return 'sent';
        } catch (Throwable $e) {
            return $this->mark($row, 'failed', $e->getMessage());
        }
    }

    /** Relance manuelle depuis le back-office (après correction d'un jeton, par exemple). */
    public function retry(SocialPost $row): ?string
    {
        $row->forceFill(['status' => 'pending', 'attempts' => 0, 'error' => null])->save();

        return $this->process($row->fresh());
    }

    public function contentFor(Model $model, bool $withImage = false): SocialContent
    {
        $l = $this->locale();
        if (blank($model->getAttribute('slug')[$l] ?? null)) {
            $l = config('elecinfo.default_locale', 'fr');
        }
        $route = $model instanceof Post ? 'blog.show' : ($model->kind === 'projet' ? 'projects.show' : 'realisations.show');
        $url = route($l.'.'.$route, $model->slugFor($l));
        $title = trim((string) $model->tr('title', $l));
        $description = Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $model->tr($model instanceof Post ? 'excerpt' : 'summary', $l))))), 300);
        $text = filled($model->social_message) ? trim((string) $model->social_message) : trim($title."\n\n".$description);

        return new SocialContent($title, $text, $url, $description, $this->hashtags(), $withImage ? $this->jpegUrl($model->loadMissing('image')->image) : null);
    }

    /** Copie JPEG de l'image (Instagram refuse le WebP), recadrée dans les proportions acceptées (4:5 à 1,91:1). */
    public function jpegUrl(?Media $media): ?string
    {
        if (! $media) {
            return null;
        }
        $disk = Storage::disk('public');
        $path = 'social/media-'.$media->id.'-'.$media->updated_at?->timestamp.'.jpg';
        if (! $disk->exists($path)) {
            if (! $media->path || ! $disk->exists($media->path)) {
                return null;
            }
            $image = (new ImageManager(Driver::class))->decodePath($disk->path($media->path));
            $image->scaleDown(width: 1440);
            [$w, $h] = [$image->width(), $image->height()];
            if ($w / $h > 1.91) {
                $image->cover((int) floor($h * 1.91), $h);
            } elseif ($w / $h < 0.8) {
                $image->cover($w, (int) floor($w / 0.8));
            }
            $disk->put($path, (string) $image->encode(new JpegEncoder(quality: 85)));
        }
        $url = $disk->url($path);

        return Str::startsWith($url, ['http://', 'https://']) ? $url : url($url);
    }

    private function mark(SocialPost $row, string $status, string $error): string
    {
        $row->forceFill(['status' => $status, 'error' => mb_substr($error, 0, 480)])->save();

        return $status;
    }
}
