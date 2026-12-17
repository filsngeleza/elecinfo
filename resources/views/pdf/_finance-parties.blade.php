<div class="footer">
    ELECINFO · {{ $company['address'] }}, {{ $company['city'] }}, RD Congo · {{ implode(' · ', $company['phones']) }} · {{ collect([$company['email'], $company['email_alt'] ?? null])->filter()->implode(' · ') }}<br>
    RCCM : {{ $company['rccm'] ?: __('à compléter') }} · Id. Nat. : {{ $company['id_nat'] ?: __('à compléter') }} · {{ __('N° impôt') }} : {{ $company['nif'] ?: __('à compléter') }}
</div>
<table width="100%" style="margin-top: 18px;">
    <tr>
        <td width="50%" style="vertical-align: top; padding-right: 10px;">
            <div class="cap">{{ __('Émetteur') }}</div>
            <strong>ELECINFO</strong><br>{{ $company['address'] }}<br>{{ $company['city'] }}, RD Congo<br>{{ implode(' · ', $company['phones']) }}<br>{{ collect([$company['email'], $company['email_alt'] ?? null])->filter()->implode(' · ') }}
        </td>
        <td width="50%" style="vertical-align: top;">
            <div class="box">
                <div class="cap">{{ __('Client') }}</div>
                <strong>{{ $client->legal_name ?: $client->name }}</strong><br>
                @if ($client->address){{ $client->address }}<br>@endif
                @if ($client->commune){{ $client->commune }}, @endif{{ $client->city }}<br>
                @if ($client->phone){{ $client->phone }}<br>@endif
                @if ($client->email){{ $client->email }}@endif
                @if ($client->rccm)<br>RCCM : {{ $client->rccm }}@endif
                @if ($client->nif) · NIF : {{ $client->nif }}@endif
            </div>
        </td>
    </tr>
</table>
