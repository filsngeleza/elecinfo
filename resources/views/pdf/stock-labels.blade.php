<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8">
<style>
    @page { margin: 12mm; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8pt; color: #0C1E26; }
    table { width: 100%; border-collapse: separate; border-spacing: 4mm; }
    td.l { width: 33%; border: 1px dashed #9AA7AE; border-radius: 4px; padding: 2.5mm; vertical-align: top; text-align: center; }
    .code { font-size: 10pt; font-weight: bold; color: #0B5E33; }
</style>
</head>
<body>
<table>
    @foreach ($items->chunk(3) as $row)
        <tr>
            @foreach ($row as $it)
                <td class="l">
                    <img src="{{ $it['qr'] }}" style="width:28mm;height:28mm" alt=""><br>
                    <span class="code">{{ $it['item']->sku }}</span><br>
                    {{ \Illuminate\Support\Str::limit($it['item']->name, 48) }}
                </td>
            @endforeach
            @for ($i = $row->count(); $i < 3; $i++)<td></td>@endfor
        </tr>
    @endforeach
</table>
</body>
</html>
