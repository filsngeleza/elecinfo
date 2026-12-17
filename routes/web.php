<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\EquipmentScanController;
use App\Http\Controllers\Portal\AttachmentController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Portal\PortalShopController;
use App\Http\Controllers\ProjectReportController;
use App\Http\Controllers\Site\AssistantController;
use App\Http\Controllers\Site\CartController;
use App\Http\Controllers\Site\CatalogController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\ContentController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\InterventionRequestController;
use App\Http\Controllers\Site\InvoicePaymentController;
use App\Http\Controllers\Site\NewsletterController;
use App\Http\Controllers\Site\PopupController;
use App\Http\Controllers\Site\PublicQuoteController;
use App\Http\Controllers\Site\QuoteRequestController;
use App\Http\Controllers\Site\SeoController;
use App\Http\Controllers\Site\SimulatorController;
use App\Http\Controllers\Site\UnsubscribeController;
use App\Http\Controllers\StockScanController;
use App\Http\Controllers\Tech\TechnicianPortalController;
use Illuminate\Support\Facades\Route;

/*
 * Site public bilingue : chaque route existe en /fr/... et /en/... avec des segments traduits
 * (lang/{locale}/routes.php). Les noms de routes sont préfixés par la langue : fr.contact, en.contact.
 * Utiliser l'assistant lroute('contact') dans les vues.
 */

Route::get('/', [HomeController::class, 'root'])->name('root');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('/manifest.webmanifest', [SeoController::class, 'manifest'])->name('manifest');
Route::get('/offline', [SeoController::class, 'offline'])->name('offline');

// Fichiers privés (pièces jointes) : accès contrôlé par politique, jamais servis depuis public/.
Route::middleware('auth')->get('/fichiers/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
// Portail technicien (M13) : application de terrain, utilisable hors connexion.
Route::middleware('auth')->prefix('technicien')->name('tech.')->controller(TechnicianPortalController::class)->group(function () {
    Route::get('/', 'app')->name('app');
    Route::get('/api/donnees', 'data')->name('data');
    Route::post('/api/sync', 'sync')->middleware('throttle:120,1')->name('sync');
    Route::get('/interventions/{ticket}/rapport.pdf', 'report')->whereNumber('ticket')->name('report');
});
Route::middleware('auth')->get('/projets/rapports/{report}', ProjectReportController::class)->whereNumber('report')->name('projects.reports.download');
// QR code des équipements (M11) : fiche équipement pour un utilisateur autorisé.
Route::middleware('auth')->get('/equipement/{token}', EquipmentScanController::class)->where('token', '[A-Za-z0-9]{32}')->name('equipment.scan');
Route::middleware('auth')->get('/stock/{token}', StockScanController::class)->where('token', '[A-Za-z0-9]{32}')->name('stock.scan');
// Simulateur de prestataire de paiement : développement et tests uniquement (404 en production).
Route::get('/desinscription/{recipient}', UnsubscribeController::class)->whereNumber('recipient')->middleware(['signed', 'throttle:quote-link'])->name('marketing.unsubscribe');
Route::get('/paiement-test/{payment}', [InvoicePaymentController::class, 'sandbox'])->name('payments.sandbox');
Route::post('/paiement-test/{payment}', [InvoicePaymentController::class, 'sandboxComplete'])->middleware('throttle:30,1')->name('payments.sandbox.complete');
// Pop-up publicitaires : clic suivi (redirection vers la destination) et comptage des affichages.
Route::get('/pub/{popup}', [PopupController::class, 'click'])->whereNumber('popup')->middleware('throttle:30,1')->name('popup.click');
Route::post('/pub/{popup}/vue', [PopupController::class, 'view'])->whereNumber('popup')->middleware('throttle:30,1')->name('popup.view');
Route::middleware('auth')->get('/documents/{document}/{version?}', DocumentDownloadController::class)->whereNumber(['document', 'version'])->name('documents.download');

foreach (array_keys(config('elecinfo.locales')) as $locale) {
    $u = fn (string $key) => trans('routes.'.$key, [], $locale);

    Route::prefix($locale)->name($locale.'.')->middleware('locale:'.$locale)->group(function () use ($u, $locale) {
        Route::get('/', [HomeController::class, 'index'])->name('home');

        Route::get($u('about'), [ContentController::class, 'page'])->defaults('key', 'about')->name('about');
        Route::get($u('vision'), [ContentController::class, 'page'])->defaults('key', 'vision')->name('vision');
        Route::get($u('contracts'), [ContentController::class, 'page'])->defaults('key', 'contracts')->name('contracts');
        Route::get($u('legal'), [ContentController::class, 'page'])->defaults('key', 'legal')->name('legal');
        Route::get($u('privacy'), [ContentController::class, 'page'])->defaults('key', 'privacy')->name('privacy');
        Route::get($u('terms'), [ContentController::class, 'page'])->defaults('key', 'terms')->name('terms');
        Route::get($u('cookies'), [ContentController::class, 'page'])->defaults('key', 'cookies')->name('cookies');
        Route::get($u('mail'), [ContentController::class, 'mail'])->name('mail');

        Route::get($u('services'), [ContentController::class, 'services'])->name('services.index');
        Route::get($u('services').'/{slug}', [ContentController::class, 'service'])->name('services.show');

        Route::get($u('realisations'), [ContentController::class, 'caseStudies'])->defaults('kind', 'realisation')->name('realisations.index');
        Route::get($u('realisations').'/{slug}', [ContentController::class, 'caseStudy'])->defaults('kind', 'realisation')->name('realisations.show');
        Route::get($u('projects'), [ContentController::class, 'caseStudies'])->defaults('kind', 'projet')->name('projects.index');
        Route::get($u('projects').'/{slug}', [ContentController::class, 'caseStudy'])->defaults('kind', 'projet')->name('projects.show');

        Route::get($u('shop'), [CatalogController::class, 'index'])->name('shop.index');
        Route::get($u('shop').'/'.$u('shop_category').'/{slug}', [CatalogController::class, 'index'])->name('shop.category');
        Route::get($u('shop').'/'.$u('compare'), [CatalogController::class, 'compare'])->name('shop.compare');
        Route::post($u('shop').'/'.$u('compare').'/{product}', [CatalogController::class, 'toggleCompare'])->whereNumber('product')->middleware('throttle:60,1')->name('shop.compare.toggle');
        Route::get($u('shop').'/{slug}', [CatalogController::class, 'show'])->name('shop.show');
        Route::post($u('shop').'/{slug}/avis', [CatalogController::class, 'review'])->middleware(['auth', 'throttle:shop'])->name('shop.review');

        Route::get($u('cart'), [CartController::class, 'show'])->name('cart.show');
        Route::post($u('cart'), [CartController::class, 'add'])->middleware('throttle:60,1')->name('cart.add');
        Route::put($u('cart'), [CartController::class, 'update'])->middleware('throttle:60,1')->name('cart.update');
        Route::post($u('cart').'/code', [CartController::class, 'code'])->middleware('throttle:shop')->name('cart.code');
        Route::redirect($u('catalog'), $u('shop'), 301)->name('catalog');

        Route::get($u('partners'), [ContentController::class, 'partners'])->name('partners');
        Route::get($u('blog'), [ContentController::class, 'posts'])->name('blog.index');
        Route::get($u('blog').'/{slug}', [ContentController::class, 'post'])->name('blog.show');
        Route::get($u('faq'), [ContentController::class, 'faq'])->name('faq');
        Route::get($u('careers'), [ContentController::class, 'careers'])->name('careers.index');
        Route::get($u('careers').'/{slug}', [ContentController::class, 'career'])->name('careers.show');

        Route::get($u('contact'), [ContactController::class, 'create'])->name('contact');
        Route::post($u('contact'), [ContactController::class, 'store'])->middleware('throttle:forms')->name('contact.store');

        Route::get($u('quote'), [QuoteRequestController::class, 'create'])->name('quote.create');
        Route::post($u('quote'), [QuoteRequestController::class, 'store'])->middleware('throttle:forms')->name('quote.store');

        Route::get($u('intervention'), [InterventionRequestController::class, 'create'])->name('intervention.create');
        Route::post($u('intervention'), [InterventionRequestController::class, 'store'])->middleware('throttle:forms')->name('intervention.store');

        Route::get($u('simulator'), [SimulatorController::class, 'show'])->name('simulator');
        Route::post($u('simulator'), [SimulatorController::class, 'compute'])->middleware('throttle:simulator')->name('simulator.compute');
        Route::post($u('simulator').'/devis', [SimulatorController::class, 'requestQuote'])->middleware('throttle:forms')->name('simulator.quote');

        Route::post('assistant', [AssistantController::class, 'ask'])->middleware('throttle:assistant')->name('assistant.ask');
        Route::post($u('newsletter'), [NewsletterController::class, 'subscribe'])->middleware('throttle:forms')->name('newsletter.subscribe');
        Route::get($u('newsletter').'/{token}/confirmer', [NewsletterController::class, 'confirm'])->name('newsletter.confirm');
        Route::get($u('newsletter').'/{token}/desinscrire', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe');

        Route::get($u('thanks'), [ContentController::class, 'thanks'])->name('thanks');

        // Acceptation ou refus d'un devis par lien sécurisé (M03).
        Route::get($u('quote_view').'/{token}', [PublicQuoteController::class, 'show'])->middleware('throttle:quote-link')->name('quotes.public');
        Route::get($u('quote_view').'/{token}/pdf', [PublicQuoteController::class, 'pdf'])->middleware('throttle:quote-link')->name('quotes.public.pdf');
        Route::post($u('quote_view').'/{token}', [PublicQuoteController::class, 'respond'])->middleware('throttle:quote-link')->name('quotes.public.respond');

        // Paiement d'une facture par lien signé (M09) : instructions de règlement, paiement en ligne s'il est activé.
        Route::middleware(['signed', 'throttle:quote-link'])->group(function () use ($u) {
            Route::get($u('invoice_view').'/{invoice}', [InvoicePaymentController::class, 'show'])->whereNumber('invoice')->name('invoices.pay');
            Route::get($u('invoice_view').'/{invoice}/pdf', [InvoicePaymentController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pay.pdf');
            Route::post($u('invoice_view').'/{invoice}', [InvoicePaymentController::class, 'start'])->whereNumber('invoice')->name('invoices.pay.start');
        });
        Route::get($u('payment_status').'/{payment}', [InvoicePaymentController::class, 'status'])->middleware('throttle:quote-link')->name('payments.status');

        // Authentification des clients.
        Route::middleware('guest')->group(function () use ($u) {
            Route::get($u('login'), [AuthController::class, 'showLogin'])->name('login');
            Route::post($u('login'), [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
            Route::get($u('register'), [AuthController::class, 'showRegister'])->name('register');
            Route::post($u('register'), [AuthController::class, 'register'])->middleware('throttle:forms')->name('register.store');
            Route::get($u('password_request'), [AuthController::class, 'showForgot'])->name('password.request');
            Route::post($u('password_request'), [AuthController::class, 'sendResetLink'])->middleware('throttle:forms')->name('password.email');
            Route::get($u('password_reset').'/{token}', [AuthController::class, 'showReset'])->name('password.reset');
            Route::post($u('password_reset'), [AuthController::class, 'reset'])->middleware('throttle:forms')->name('password.update');
        });

        Route::middleware('auth')->group(function () use ($u, $locale) {
            Route::post('deconnexion', [AuthController::class, 'logout'])->name('logout');
            Route::get($u('portal').'/verification', [AuthController::class, 'verifyNotice'])->name('verification.notice');
            Route::post($u('portal').'/verification', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1')->name('verification.send');
            Route::get($u('portal').'/verification/{id}/{hash}', [AuthController::class, 'verify'])->middleware('signed')->name('verification.verify');

            Route::middleware(['verified:'.$locale.'.verification.notice', 'client'])->prefix($u('portal'))->name('portal.')->group(function () use ($u) {
                Route::get('/', [PortalController::class, 'dashboard'])->name('dashboard');
                Route::get('/devis/{quote}', [PortalController::class, 'quote'])->name('quote');
                Route::get('/demandes/{quoteRequest}', [PortalController::class, 'quoteRequest'])->name('request');
                Route::get('/interventions/{ticket}', [PortalController::class, 'ticket'])->name('ticket');
                Route::post('/interventions/{ticket}/evaluation', [PortalController::class, 'rate'])->whereNumber('ticket')->middleware('throttle:forms')->name('ticket.rate');
                Route::get('/profil', [PortalController::class, 'profile'])->name('profile');
                Route::put('/profil', [PortalController::class, 'updateProfile'])->name('profile.update');
                Route::get('/'.$u('checkout'), [CartController::class, 'checkout'])->name('checkout');
                Route::post('/'.$u('checkout'), [CartController::class, 'place'])->middleware('throttle:shop')->name('checkout.place');
                Route::get('/commandes', [PortalShopController::class, 'index'])->name('orders.index');
                Route::get('/commandes/{order}', [PortalShopController::class, 'show'])->whereNumber('order')->name('orders.show');
                Route::get('/commandes/{order}/pdf', [PortalShopController::class, 'pdf'])->whereNumber('order')->name('orders.pdf');
                Route::post('/commandes/{order}/validation', [PortalShopController::class, 'approve'])->whereNumber('order')->name('orders.approve');
                Route::post('/commandes/{order}/retour', [PortalShopController::class, 'requestReturn'])->whereNumber('order')->middleware('throttle:shop')->name('orders.return');
                Route::get('/garanties/{warranty}', [PortalShopController::class, 'warranty'])->whereNumber('warranty')->name('warranty');
            });
        });
    });
}
