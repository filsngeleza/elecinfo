<div x-data="{ files: [] }">
    <label for="files" class="field-label">{{ $label ?? __('Photos, factures ou plans') }}</label>
    <label for="files" class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-md border-2 border-dashed border-line bg-mist/50 px-4 py-8 text-center hover:border-deep">
        <x-lucide name="upload" class="size-7 text-energy" />
        <span class="text-[15px] font-semibold text-navy">{{ __('Ajouter des fichiers') }}</span>
        <span class="text-[13px] text-steel">{{ __('JPG, PNG, WebP ou PDF · 10 Mo maximum par fichier · 5 fichiers au plus') }}</span>
    </label>
    <input id="files" name="files[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" class="sr-only"
           @change="files = Array.from($event.target.files).map(f => ({ name: f.name, size: (f.size / 1048576).toFixed(1), tooBig: f.size > 10485760 }))">
    <ul class="mt-3 space-y-1 text-sm" x-show="files.length" x-cloak>
        <template x-for="f in files" :key="f.name">
            <li class="flex items-center gap-2" :class="f.tooBig ? 'text-danger' : 'text-steel'"><x-lucide name="file-text" class="size-4" /><span x-text="f.name + ' (' + f.size + ' Mo)' + (f.tooBig ? ' : {{ __('trop lourd') }}' : '')"></span></li>
        </template>
    </ul>
    @if ($errors->has('files') || $errors->has('files.*'))<p class="field-error">{{ $errors->first('files') ?: $errors->first('files.*') }}</p>@endif
</div>
