<?php

namespace App\Translation;

use App\Support\SiteTexts;
use Illuminate\Contracts\Translation\Loader;

/**
 * Chargeur de traductions : les textes modifiés dans « Textes du site » remplacent ceux des fichiers de langue.
 * Seul le groupe JSON (__('Texte en français')) est concerné.
 */
class SiteTextLoader implements Loader
{
    public function __construct(private Loader $inner) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->inner->load($locale, $group, $namespace);
        if ($group === '*' && ($namespace === '*' || $namespace === null)) {
            $overrides = SiteTexts::overrides($locale);
            if ($overrides) {
                $lines = array_merge(is_array($lines) ? $lines : [], $overrides);
            }
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->inner->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->inner->namespaces();
    }

    public function __call($method, $args)
    {
        return $this->inner->{$method}(...$args);
    }
}
