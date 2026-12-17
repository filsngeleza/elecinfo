@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ rtrim(config('app.url'), '/') }}/brand/elecinfo_logo-email.png" class="logo" width="240" height="63" alt="ELECINFO · {{ __('Énergie · Électricité · Technologies') }}">
</a>
</td>
</tr>
