@props(['state' => null])

@php
    $code = $state === null ? 'unknown' : (int) $state;
    $label = \App\Models\Articulo::STATUSES[$code] ?? 'Estado sin clasificar';
@endphp
<span {{ $attributes->class(['article-status', 'article-status--' . $code]) }}>{{ $label }}</span>
