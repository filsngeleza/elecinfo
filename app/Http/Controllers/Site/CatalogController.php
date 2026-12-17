<?php

namespace App\Http\Controllers\Site;

use App\Ai\Assist;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ShopCategory;
use App\Services\ShopOrderService;
use App\Services\ShopPricing;
use App\Services\ShopSearch;
use App\Services\ShopService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Boutique en ligne (M06) : catalogue par catégories, recherche tolérante aux fautes, filtres par caractéristique,
 * fiche produit (galerie, documents, disponibilité, avis publiés), comparaison jusqu'à 4 produits.
 */
class CatalogController extends Controller
{
    public const CATEGORIES = ['solaire', 'electricite', 'informatique', 'electronique', 'securite'];

    public const COMPARE_MAX = 4;

    public function __construct(private ShopService $shop, private ShopPricing $pricing) {}

    public function index(Request $request, ?string $slug = null): View
    {
        $category = $slug ? ShopCategory::query()->whereSlug($slug)->firstOrFail() : null;
        $q = trim((string) $request->query('q'));
        $base = Product::query()->published();
        if ($category) {
            $base->whereHas('categories', fn ($w) => $w->whereIn('shop_categories.id', $category->descendantIds()));
        }
        // Filtres par caractéristique : bornes min / max.
        $filters = [];
        foreach (array_keys(Product::FEATURES) as $key) {
            foreach (['min', 'max'] as $b) {
                $v = $request->query("f_{$key}_{$b}");
                if (is_numeric($v)) {
                    $filters[$key][$b] = (float) $v;
                }
            }
        }
        $ids = (clone $base)->pluck('id')->all();
        if ($filters) {
            $ids = Product::query()->whereIn('id', $ids ?: [0])->get(['id', 'features'])->filter(function (Product $p) use ($filters) {
                foreach ($filters as $key => $b) {
                    $v = $p->feature($key);
                    if ($v === null || (isset($b['min']) && $v < $b['min']) || (isset($b['max']) && $v > $b['max'])) {
                        return false;
                    }
                }

                return true;
            })->pluck('id')->all();
        }
        if ($q !== '') {
            $ids = app(ShopSearch::class)->search($q, $ids);
        }
        $page = max(1, (int) $request->query('page', 1));
        $slice = array_slice($ids, ($page - 1) * 12, 12);
        $items = Product::query()->whereIn('id', $slice ?: [0])->with('image')->get()->sortBy(fn ($p) => array_search($p->id, $slice))->values();
        if ($q === '') {
            $items = $items->sortBy(fn ($p) => [$p->category, $p->tr('name')])->values();
        }
        $products = new LengthAwarePaginator($items, count($ids), 12, $page, ['path' => $request->url(), 'query' => $request->query()]);

        // Caractéristiques présentes dans la sélection (pour proposer les filtres utiles).
        $available = Product::query()->whereIn('id', (clone $base)->pluck('id')->all() ?: [0])->pluck('features')
            ->flatMap(fn ($f) => array_keys(array_filter((array) $f, fn ($v) => $v !== null && $v !== '')))->unique()->values()->all();

        if ($category) {
            $alt = [];
            foreach (array_keys(config('elecinfo.locales')) as $l) {
                $alt[$l] = route($l.'.shop.category', $category->slugFor($l));
            }
            view()->share('alternates', $alt);
        }

        return view('site.shop.index', [
            'products' => $products, 'category' => $category, 'q' => $q, 'filters' => $filters, 'featureKeys' => $available,
            'tree' => ShopCategory::query()->whereNull('parent_id')->with('children')->orderBy('position')->get(),
            'client' => $request->user()?->client, 'compare' => $this->compareIds($request),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $product = Product::query()->published()->whereSlug($slug)->with(['image', 'categories', 'files.media'])->firstOrFail();
        $alt = [];
        foreach (array_keys(config('elecinfo.locales')) as $l) {
            $alt[$l] = route($l.'.shop.show', $product->slugFor($l));
        }
        view()->share('alternates', $alt);
        $reviews = ProductReview::query()->published()->where('product_id', $product->id)->with('user')->latest()->get();
        $user = $request->user();

        return view('site.shop.show', [
            'product' => $product, 'price' => $this->pricing->priceFor($product, $user?->client), 'availability' => $this->shop->availability($product),
            'reviews' => $reviews, 'canReview' => $user && ! $user->is_staff && app(ShopOrderService::class)->canReview($user, $product) !== null,
            'compare' => $this->compareIds($request),
            'complementary' => app(Assist::class)->complementaryProducts($product), // M19 : affiché seulement avec un catalogue suffisant
        ]);
    }

    public function compare(Request $request): View
    {
        $ids = $this->compareIds($request);
        $products = Product::query()->published()->whereIn('id', $ids ?: [0])->with('image')->get();
        $keys = collect(array_keys(Product::FEATURES))->filter(fn ($k) => $products->contains(fn ($p) => $p->feature($k) !== null))->values()->all();
        $client = $request->user()?->client;

        return view('site.shop.compare', [
            'products' => $products, 'keys' => $keys,
            'prices' => $products->mapWithKeys(fn ($p) => [$p->id => $this->pricing->priceFor($p, $client)]),
            'availability' => $products->mapWithKeys(fn ($p) => [$p->id => $this->shop->availability($p)]),
        ]);
    }

    public function toggleCompare(Request $request, Product $product): RedirectResponse
    {
        $ids = $this->compareIds($request);
        if (in_array($product->id, $ids, true)) {
            $ids = array_values(array_diff($ids, [$product->id]));
        } elseif (count($ids) >= self::COMPARE_MAX) {
            return back()->with('status', __('Vous comparez déjà :n produits : retirez-en un pour en ajouter un autre.', ['n' => self::COMPARE_MAX]));
        } else {
            $ids[] = $product->id;
        }
        $request->session()->put('compare', $ids);

        return back();
    }

    public function review(Request $request, string $slug, ShopOrderService $orders): RedirectResponse
    {
        $product = Product::query()->published()->whereSlug($slug)->firstOrFail();
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'title' => ['nullable', 'string', 'max:120'], 'body' => ['required', 'string', 'max:2000']]);
        $orders->review($request->user(), $product, $data);

        return back()->with('status', __('Merci : votre avis sera publié après relecture par notre équipe.'));
    }

    /** @return list<int> */
    private function compareIds(Request $request): array
    {
        return array_values(array_map('intval', array_slice((array) $request->session()->get('compare', []), 0, self::COMPARE_MAX)));
    }

    public static function categoryLabels(): array
    {
        return ['solaire' => __('Solaire et stockage'), 'electricite' => __('Matériel électrique'), 'informatique' => __('Informatique et réseaux'), 'electronique' => __('Composants électroniques'), 'securite' => __('Sécurité électronique')];
    }

    public static function featureLabel(string $key): string
    {
        $f = Product::FEATURES[$key] ?? [$key, $key, ''];

        return app()->getLocale() === 'en' ? $f[1] : $f[0];
    }

    public static function featureValue(string $key, ?float $v): string
    {
        if ($v === null) {
            return '—';
        }
        $unit = Product::FEATURES[$key][2] ?? '';
        if ($unit === 'mois') {
            $unit = __('mois');
        }

        return num($v, fmod($v, 1) ? 1 : 0).' '.$unit;
    }
}
