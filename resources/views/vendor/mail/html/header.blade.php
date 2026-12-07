@props(['url'])
@php
    $logo = \App\Support\Media\BrandLogoSources::fromManifest()->forPreset('md');
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ $logo['src'] }}" alt="{{ config('app.name') }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" style="width: {{ $logo['width'] }}px; height: {{ $logo['height'] }}px; max-height: none;">
</a>
</td>
</tr>
