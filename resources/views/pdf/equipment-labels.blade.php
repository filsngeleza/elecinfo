<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8">
<style>
    @page { margin: 12mm; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8pt; color: #0C1E26; }
    table { width: 100%; border-collapse: separate; border-spacing: 4mm; }
    td.l { width: 50%; border: 1px dashed #9AA7AE; border-radius: 4px; padding: 3mm; vertical-align: top; }
    .code { font-size: 12pt; font-weight: bold; color: #0B5E33; }
    .muted { color: #5E6B73; }
</style>
</head>
<body>
<table>
    @foreach ($items->chunk(2) as $row)
        <tr>
            @foreach ($row as $it)
                <td class="l">
                    <table style="border-spacing:0"><tr>
                        <td style="width:34mm;vertical-align:top"><img src="{{ $it['qr'] }}" style="width:32mm;height:32mm" alt=""></td>
                        <td style="vertical-align:top;padding-left:3mm">
                            <img src="{{ $logo }}" style="height:9mm" alt="ELECINFO"><br>
                            <span class="code">{{ $it['eq']->code }}</span><br>
                            {{ $it['eq']->name }}<br>
                            <span class="muted">{{ $it['eq']->client->name }} · {{ $it['eq']->site->name }}</span><br>
                            <span class="muted">{{ implode(' · ', $company['phones']) }}</span>
                        </td>
                    </tr></table>
                </td>
            @endforeach
            @if ($row->count() === 1)<td></td>@endif
        </tr>
    @endforeach
</table>
</body>
</html>
