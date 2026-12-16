{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($entries as $e)
@foreach ($e['alts'] as $l => $loc)
    <url>
        <loc>{{ $loc }}</loc>
@foreach ($e['alts'] as $l2 => $alt)
        <xhtml:link rel="alternate" hreflang="{{ $l2 }}" href="{{ $alt }}"/>
@endforeach
@if ($e['lastmod'])
        <lastmod>{{ $e['lastmod']->toAtomString() }}</lastmod>
@endif
    </url>
@endforeach
@endforeach
</urlset>
