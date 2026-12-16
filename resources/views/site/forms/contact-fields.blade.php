{{-- Coordonnées communes aux formulaires de devis et d'intervention. --}}
@php $u = auth()->user(); @endphp
<div class="grid gap-5 sm:grid-cols-2">
    <div>
        <label for="name" class="field-label">{{ __('Nom et prénom') }} <span class="text-danger" aria-hidden="true">*</span></label>
        <input id="name" name="name" value="{{ old('name', $u?->name) }}" required autocomplete="name" class="input" @error('name') aria-invalid="true" @enderror>
        @error('name')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="company" class="field-label">{{ __('Entreprise ou institution') }}</label>
        <input id="company" name="company" value="{{ old('company') }}" autocomplete="organization" class="input">
        <p class="field-hint">{{ __('Laisser vide pour un particulier') }}</p>
    </div>
    <div>
        <label for="phone" class="field-label">{{ __('Téléphone') }} <span class="text-danger" aria-hidden="true">*</span></label>
        <input id="phone" name="phone" type="tel" value="{{ old('phone', $u?->phone) }}" required autocomplete="tel" inputmode="tel" placeholder="+243 8XX XXX XXX" class="input" @error('phone') aria-invalid="true" @enderror>
        @error('phone')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="email" class="field-label">{{ __('E-mail') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email', $u?->email) }}" autocomplete="email" class="input" @error('email') aria-invalid="true" @enderror>
        <p class="field-hint">{{ __('Pour recevoir l\'accusé de réception et le devis') }}</p>
        @error('email')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <fieldset class="sm:col-span-2">
        <legend class="field-label">{{ __('Comment préférez-vous être contacté ?') }}</legend>
        <div class="grid gap-2 sm:grid-cols-3">
            @foreach (['phone' => __('Appel téléphonique'), 'whatsapp' => 'WhatsApp', 'email' => __('E-mail')] as $v => $label)
                <label class="choice"><input type="radio" name="preferred_contact" value="{{ $v }}" @checked(old('preferred_contact', 'phone') === $v)><span>{{ $label }}</span></label>
            @endforeach
        </div>
    </fieldset>
</div>
<div class="mt-6 space-y-3">
    <label class="flex items-start gap-3 text-[15px]">
        <input type="checkbox" name="privacy" value="1" required class="mt-1 size-4 accent-deep" @checked(old('privacy'))>
        <span>{!! __('J\'accepte que mes données soient utilisées pour traiter ma demande, conformément à la :link.', ['link' => '<a href="'.lroute('privacy').'" target="_blank">'.e(__('politique de confidentialité')).'</a>']) !!} <span class="text-danger" aria-hidden="true">*</span></span>
    </label>
    @error('privacy')<p class="field-error">{{ $message }}</p>@enderror
    <label class="flex items-start gap-3 text-[15px] text-steel">
        <input type="checkbox" name="marketing_consent" value="1" class="mt-1 size-4 accent-deep" @checked(old('marketing_consent'))>
        <span>{{ __('J\'accepte de recevoir occasionnellement des conseils et offres d\'ELECINFO (facultatif).') }}</span>
    </label>
</div>
<input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
