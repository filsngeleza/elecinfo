<?php

namespace Database\Seeders;

use App\Models\Faq;
use App\Models\Page;
use App\Models\PostCategory;
use App\Models\Service;
use App\Support\SeoDefaults;
use Illuminate\Database\Seeder;

/** Contenu initial réel (services, pages, FAQ). Idempotent : ne remplace pas un contenu déjà modifié. */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (require __DIR__.'/content/services.php' as $s) {
            Service::query()->firstOrCreate(['domain' => $s['domain']], [...$s, 'status' => 'published']);
        }

        foreach (require __DIR__.'/content/pages.php' as $p) {
            $legal = $p['legal'] ?? false;
            unset($p['legal']);
            Page::query()->firstOrCreate(['key' => $p['key']], [...$p, 'status' => 'published', 'needs_legal_review' => $legal]);
        }

        SeoDefaults::fillEmpty();

        if (! Faq::query()->exists()) {
            foreach (require __DIR__.'/content/faqs.php' as $i => $f) {
                Faq::query()->create(['topic' => $f['topic'], 'question' => $f['q'], 'answer' => $f['a'], 'position' => $i]);
            }
        }

        foreach ([['fr' => 'Conseils', 'en' => 'Advice', 'sf' => 'conseils', 'se' => 'advice'], ['fr' => 'Vie de l\'entreprise', 'en' => 'Company news', 'sf' => 'entreprise', 'se' => 'company']] as $c) {
            PostCategory::query()->firstOrCreate(['slug->fr' => $c['sf']], ['name' => ['fr' => $c['fr'], 'en' => $c['en']], 'slug' => ['fr' => $c['sf'], 'en' => $c['se']]]);
        }
    }
}
