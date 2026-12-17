<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8">@include('pdf._finance-style')</head>
<body>
    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>{{ __('CERTIFICAT DE GARANTIE') }}</h1>
                <div class="sora" style="font-size: 11pt; font-weight: 600;">{{ $w->number }}</div>
            </td>
        </tr>
    </table>

    @include('pdf._finance-parties', ['client' => $w->client])

    <table class="plan" style="margin-top: 16px;">
        <tr><td width="30%" class="muted">{{ __('Produit') }}</td><td>{{ $w->orderItem->description }}</td></tr>
        @if ($w->serial)<tr><td class="muted">{{ __('Numéro de série') }}</td><td>{{ $w->serial }}</td></tr>@endif
        <tr><td class="muted">{{ __('Commande') }}</td><td>{{ $w->orderItem->order->number }}</td></tr>
        <tr><td class="muted">{{ __('Début de garantie') }}</td><td>{{ $w->starts_on->format('d/m/Y') }}</td></tr>
        <tr><td class="muted">{{ __('Fin de garantie') }}</td><td>{{ $w->ends_on->format('d/m/Y') }}</td></tr>
    </table>

    <p style="margin-top: 20px;">{{ __('ELECINFO garantit ce produit contre les défauts de fabrication pendant la durée indiquée, dans les conditions du fabricant. La garantie ne couvre pas les dommages dus à une mauvaise installation par un tiers, une surtension, une utilisation non conforme ou une intervention non autorisée.') }}</p>
    <p class="muted" style="margin-top: 12px;">{{ __('Présentez ce certificat et la facture pour toute demande de prise en charge.') }}</p>
</body>
</html>
