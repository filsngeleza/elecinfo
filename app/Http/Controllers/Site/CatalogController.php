<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Catalogue du matériel (base du module M06). La commande en ligne et le paiement arrivent en phase 7 :
 * en attendant, chaque fiche mène à une demande de devis pré-remplie (aucun bouton fictif).
 */
class CatalogController extends Controller
{
    public const CATEGORIES = ['solaire', 'electricite', 'informatique', 'electronique', 'securite'];

    public function index(Request $request): View
    {
        $cat = in_array($request->query('categorie'), self::CATEGORIES, true) ? $request->query('categorie') : null;
        $q = trim((string) $request->query('q'));
        $products = Product::query()->published()->with('image')
            ->when($cat, fn ($w) => $w->where('category', $cat))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name->'.app()->getLocale(), 'like', '%'.$q.'%')->orWhere('brand', 'like', '%'.$q.'%')->orWhere('sku', 'like', '%'.$q.'%')))
            ->orderBy('category')->paginate(12)->withQueryString();

        return view('site.shop.index', ['products' => $products, 'category' => $cat, 'q' => $q]);
    }

    public function show(string $slug): View
    {
        $product = Product::query()->published()->whereSlug($slug)->with('image')->firstOrFail();
        $alt = [];
        foreach (array_keys(config('elecinfo.locales')) as $l) {
            $alt[$l] = route($l.'.shop.show', $product->slugFor($l));
        }
        view()->share('alternates', $alt);

        return view('site.shop.show', ['product' => $product]);
    }

    public static function categoryLabels(): array
    {
        return ['solaire' => __('Solaire et stockage'), 'electricite' => __('Matériel électrique'), 'informatique' => __('Informatique et réseaux'), 'electronique' => __('Composants électroniques'), 'securite' => __('Sécurité électronique')];
    }
}
