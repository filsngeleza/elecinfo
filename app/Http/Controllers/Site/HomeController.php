<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\CaseStudy;
use App\Models\Partner;
use App\Models\Post;
use App\Models\Testimonial;
use App\Support\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Redirige la racine vers la langue préférée du visiteur (session, puis navigateur). */
    public function root(Request $request): RedirectResponse
    {
        $locales = array_keys(config('elecinfo.locales'));
        $locale = $request->session()->get('locale') ?: $request->getPreferredLanguage($locales) ?: config('elecinfo.default_locale');

        return redirect()->route($locale.'.home', status: 302);
    }

    public function index(): View
    {
        return view('site.home', [
            'services' => SiteData::services(),
            'caseStudies' => CaseStudy::query()->published()->with('image')->latest('completed_on')->limit(3)->get(),
            'testimonials' => Testimonial::query()->displayable()->latest('approved_at')->limit(3)->get(),
            'posts' => Post::query()->published()->with(['image', 'category'])->latest('publish_at')->limit(3)->get(),
            'partners' => Partner::query()->displayable()->with('logo')->limit(12)->get(),
        ]);
    }
}
