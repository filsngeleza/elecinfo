@extends('portal.layout', ['title' => __('Mon profil')])
@section('portal')
    <div class="max-w-xl">
        <h1 class="h-section">{{ __('Mon profil') }}</h1>
        <form method="post" action="{{ lroute('portal.profile.update') }}" class="mt-6 space-y-5">@csrf @method('put')
            <div><label for="name" class="field-label">{{ __('Nom et prénom') }}</label><input id="name" name="name" value="{{ old('name', $user->name) }}" required class="input">@error('name')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label class="field-label">{{ __('E-mail') }}</label><input value="{{ $user->email }}" disabled class="input bg-mist"><p class="field-hint">{{ __('Pour changer d\'adresse e-mail, contactez-nous.') }}</p></div>
            <div><label for="phone" class="field-label">{{ __('Téléphone') }}</label><input id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" required class="input">@error('phone')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label for="locale" class="field-label">{{ __('Langue des e-mails') }}</label><select id="locale" name="locale" class="input">@foreach (config('elecinfo.locales') as $l => $label)<option value="{{ $l }}" @selected($user->locale === $l)>{{ $label }}</option>@endforeach</select></div>
            @if ($user->client)
                <fieldset class="space-y-3">
                    <legend class="field-label">{{ __('Communications') }}</legend>
                    <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="whatsapp_opt_in" value="1" class="mt-1" @checked(old('whatsapp_opt_in', (bool) $user->client->whatsapp_opt_in_at))> <span>{{ __('Recevoir le suivi de mes demandes, rendez-vous et commandes par WhatsApp') }}</span></label>
                    <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="marketing_consent" value="1" class="mt-1" @checked(old('marketing_consent', (bool) $user->client->marketing_consent))> <span>{{ __('Recevoir les informations et offres d\'ELECINFO (désinscription possible à tout moment)') }}</span></label>
                </fieldset>
            @endif
            <button class="btn-primary" type="submit">{{ __('Enregistrer') }}</button>
        </form>
        <p class="mt-8 text-sm text-steel">{{ __('Pour exercer vos droits d\'accès, de rectification ou de suppression de vos données, écrivez à :email.', ['email' => company('email')]) }}</p>
    </div>
@endsection
