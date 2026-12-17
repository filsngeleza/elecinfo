<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\User;
use App\Services\Audit;
use App\Services\LeadService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Authentification des clients (espace client). Le personnel se connecte au back-office (/admin) avec MFA.
 * Protection contre la force brute : limitation par e-mail + IP (AppServiceProvider, ENF-SEC-07).
 */
class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        if (! Auth::attempt(['email' => mb_strtolower($data['email']), 'password' => $data['password'], 'is_active' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('Identifiants incorrects ou compte désactivé.')]);
        }
        $request->session()->regenerate();

        if ($request->user()->is_staff) {
            // Technicien : portail terrain (M13) ; autres membres du personnel : back-office.
            return $request->user()->hasRole('technicien') && ! $request->user()->can('tickets.manage')
                ? redirect()->intended(route('tech.app'))
                : redirect('/admin');
        }

        return redirect()->intended(lroute('portal.dashboard'));
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request, LeadService $leads): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:160', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^[+0-9\s().-]{8,20}$/'],
            'company' => ['nullable', 'string', 'max:160'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
            'privacy' => ['accepted'],
        ], [], ['name' => __('nom'), 'phone' => __('téléphone'), 'password' => __('mot de passe'), 'privacy' => __('politique de confidentialité')]);

        $email = mb_strtolower($data['email']);
        $user = DB::transaction(function () use ($data, $email, $leads) {
            // Rattachement à la fiche CRM existante uniquement après vérification de l'e-mail (voir verify()).
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $email,
                'phone' => $leads->normalizePhone($data['phone']),
                'password' => $data['password'],
                'locale' => app()->getLocale(),
                'is_staff' => false,
            ]);
            $user->assignRole(! empty($data['company']) ? 'client_entreprise' : 'client_particulier');

            return $user;
        });
        session(['register.company' => $data['company'] ?? null]);

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to(lroute('verification.notice'));
    }

    public function verifyNotice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail() ? redirect()->to(lroute('portal.dashboard')) : view('auth.verify');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back()->with('status', __('Un nouveau lien de vérification vient de vous être envoyé.'));
    }

    public function verify(EmailVerificationRequest $request, LeadService $leads): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $request->fulfill();
        }
        // L'adresse est prouvée : on rattache le compte à la fiche client existante (demandes déjà faites) ou on la crée.
        if (! $user->client_id) {
            $client = Client::query()->where('email', $user->email)->first()
                ?? $leads->findOrCreateClient(['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'company' => session('register.company'), 'locale' => $user->locale], 'web', null, matchPhone: false);
            $user->update(['client_id' => $client->id]);
            Audit::log('client.account_linked', $client, ['user_id' => $user->id], $user->id);
        }

        return redirect()->to(lroute('portal.dashboard'))->with('status', __('Votre adresse e-mail est vérifiée. Bienvenue dans votre espace client.'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(lroute('home'));
    }

    public function showForgot(): View
    {
        return view('auth.forgot');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        try {
            Password::sendResetLink(['email' => mb_strtolower($request->input('email'))]);
        } catch (TransportExceptionInterface $e) {
            // Messagerie indisponible (identifiants SMTP, panne) : message clair plutôt qu'une erreur 500.
            report($e);

            return back()->withInput()->withErrors(['email' => __('La messagerie du site est indisponible. Réessayez plus tard ou contactez l\'administrateur.')]);
        }

        // Même réponse que le compte existe ou non (pas d'énumération des comptes).
        return back()->with('status', __('Si un compte existe pour cette adresse, un lien de réinitialisation vient d\'être envoyé.'));
    }

    public function showReset(Request $request, string $token): View
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate(['token' => ['required'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
            Audit::log('auth.password_reset', $user, [], $user->id);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('Ce lien de réinitialisation est invalide ou expiré.')]);
        }

        return redirect()->to(lroute('login'))->with('status', __('Votre mot de passe a été modifié. Vous pouvez vous connecter.'));
    }
}
