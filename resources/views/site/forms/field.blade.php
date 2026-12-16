{{-- Champ dynamique du formulaire de devis. $f : définition, $prefix : identifiant du groupe. --}}
@php
    $name = 'answers['.$f['name'].']';
    $key = 'answers.'.$f['name'];
    $id = $prefix.'-'.$f['name'];
    $old = old($key);
    $err = $errors->first($key) ?: $errors->first($key.'.*');
@endphp
<div @class(['sm:col-span-2' => in_array($f['type'], ['radio', 'checkboxes', 'textarea'])])>
    @if (in_array($f['type'], ['radio', 'checkboxes']))
        <fieldset>
            <legend class="field-label">{{ $f['label'] }}@if (! empty($f['required'])) <span class="text-danger" aria-hidden="true">*</span>@endif</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($f['options'] as $v => $label)
                    <label class="choice">
                        @if ($f['type'] === 'radio')
                            <input type="radio" name="{{ $name }}" value="{{ $v }}" @checked($old === $v) @if (! empty($f['required'])) required @endif>
                        @else
                            <input type="checkbox" name="{{ $name }}[]" value="{{ $v }}" @checked(in_array($v, (array) $old, true))>
                        @endif
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @else
        <label for="{{ $id }}" class="field-label">{{ $f['label'] }}@if (! empty($f['required'])) <span class="text-danger" aria-hidden="true">*</span>@endif</label>
        @if ($f['type'] === 'select')
            <select id="{{ $id }}" name="{{ $name }}" class="input" @if (! empty($f['required'])) required @endif @if ($err) aria-invalid="true" @endif>
                <option value="">{{ __('Choisir…') }}</option>
                @foreach ($f['options'] as $v => $label)<option value="{{ $v }}" @selected($old === $v)>{{ $label }}</option>@endforeach
            </select>
        @elseif ($f['type'] === 'textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="4" class="input" @if (! empty($f['required'])) required @endif>{{ $old }}</textarea>
        @else
            <input id="{{ $id }}" name="{{ $name }}" value="{{ $old }}" class="input" type="{{ $f['type'] === 'number' ? 'number' : 'text' }}" @if ($f['type'] === 'number') inputmode="numeric" min="{{ $f['min'] ?? 0 }}" @endif @if (! empty($f['required'])) required @endif>
        @endif
    @endif
    @if (! empty($f['hint']))<p class="field-hint">{{ $f['hint'] }}</p>@endif
    @if ($err)<p class="field-error">{{ $err }}</p>@endif
</div>
