<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\CaseStudy;
use App\Models\Faq;
use App\Models\JobOffer;
use App\Models\Page;
use App\Models\Partner;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Service;
use App\Support\SiteData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContentController extends Controller
{
    public function page(Request $request, string $key): View
    {
        $page = Page::query()->where('key', $key)->published()->with('image')->firstOrFail();

        return view('site.page', ['page' => $page]);
    }

    public function services(): View
    {
        return view('site.services.index', ['services' => SiteData::services()]);
    }

    public function service(string $slug): View
    {
        $service = Service::query()->published()->whereSlug($slug)->with('image')->firstOrFail();
        $this->shareAlternates('services.show', $service);
        $cases = CaseStudy::query()->published()->where('domain', $service->domain)->with('image')->latest('completed_on')->limit(3)->get();

        return view('site.services.show', ['service' => $service, 'cases' => $cases, 'others' => SiteData::services()->where('id', '!=', $service->id)]);
    }

    public function caseStudies(Request $request, string $kind): View
    {
        $domain = $request->query('domaine');
        $items = CaseStudy::query()->published()->where('kind', $kind)
            ->when($domain && config('elecinfo.domains.'.$domain), fn ($q) => $q->where('domain', $domain))
            ->with('image')->latest('completed_on')->paginate(9)->withQueryString();

        return view('site.cases.index', ['items' => $items, 'kind' => $kind, 'domain' => $domain]);
    }

    public function caseStudy(string $slug, string $kind): View
    {
        $cs = CaseStudy::query()->published()->where('kind', $kind)->whereSlug($slug)->with('image')->firstOrFail();
        $this->shareAlternates(($kind === 'projet' ? 'projects' : 'realisations').'.show', $cs);

        return view('site.cases.show', ['cs' => $cs]);
    }

    public function partners(): View
    {
        return view('site.partners', ['partners' => Partner::query()->displayable()->with('logo')->get()]);
    }

    public function posts(Request $request): View
    {
        $category = $request->query('categorie') ? PostCategory::query()->whereSlug($request->query('categorie'))->first() : null;
        $posts = Post::query()->published()->with(['image', 'category'])
            ->when($category, fn ($q) => $q->where('post_category_id', $category->id))
            ->latest('publish_at')->paginate(9)->withQueryString();

        return view('site.blog.index', ['posts' => $posts, 'categories' => PostCategory::query()->whereHas('posts', fn ($q) => $q->published())->get(), 'category' => $category]);
    }

    public function post(string $slug): View
    {
        $post = Post::query()->published()->whereSlug($slug)->with(['image', 'category', 'author'])->firstOrFail();
        $this->shareAlternates('blog.show', $post);

        return view('site.blog.show', ['post' => $post, 'related' => Post::query()->published()->whereKeyNot($post->id)->with(['image', 'category'])->latest('publish_at')->limit(3)->get()]);
    }

    public function faq(): View
    {
        return view('site.faq', ['faqs' => Faq::query()->where('is_visible', true)->orderBy('position')->get()->groupBy('topic')]);
    }

    public function careers(): View
    {
        return view('site.careers.index', ['offers' => JobOffer::query()->published()->where(fn ($q) => $q->whereNull('closes_on')->orWhere('closes_on', '>=', today()))->latest('publish_at')->get()]);
    }

    public function career(string $slug): View
    {
        $offer = JobOffer::query()->published()->whereSlug($slug)->firstOrFail();
        $this->shareAlternates('careers.show', $offer);

        return view('site.careers.show', ['offer' => $offer]);
    }

    public function thanks(Request $request): View
    {
        return view('site.thanks', ['kind' => session('thanks')['kind'] ?? 'contact', 'reference' => session('thanks')['reference'] ?? null]);
    }

    /** URLs alternatives (sélecteur de langue, hreflang) pour les contenus dont le slug est traduit. */
    private function shareAlternates(string $route, Model $model): void
    {
        $alt = [];
        foreach (array_keys(config('elecinfo.locales')) as $l) {
            $alt[$l] = route($l.'.'.$route, $model->slugFor($l));
        }
        view()->share('alternates', $alt);
    }

    /** Page « Messagerie » de l'équipe : accès au webmail OVHcloud et signature e-mail à la charte (non indexée). */
    public function mail(): View
    {
        return view('site.mail');
    }
}
