@props([
    'href' => null,
    // ink    — tünd düymə, hover-də sarı piksel doldurma (əsas hərəkət)
    // yellow — sarı düymə, hover-də tünd doldurma
    // ghost  — kontur, hover-də tünd doldurma
    'variant' => 'ink',
    'arrow' => true,
    'magnetic' => false,
])
@php
    $tag = $href ? 'a' : 'button';
    $classes = 'pbtn pbtn--'.$variant;
@endphp
<{{ $tag }}
    @if ($href) href="{{ $href }}" @endif
    {{ $attributes->merge(['class' => $classes]) }}
    @if ($magnetic) data-magnetic @endif
>
    <span class="pbtn-fill" aria-hidden="true"></span>
    <span class="pbtn-label">
        <span class="pbtn-roll">{{ $slot }}</span>
        <span class="pbtn-roll pbtn-roll--b" aria-hidden="true">{{ $slot }}</span>
    </span>
    @if ($arrow)
        <span class="pbtn-ico" aria-hidden="true">
            <svg class="pbtn-arr" viewBox="0 0 16 16"><path d="M2 8h11M9 4l4 4-4 4"/></svg>
            <svg class="pbtn-arr pbtn-arr--b" viewBox="0 0 16 16"><path d="M2 8h11M9 4l4 4-4 4"/></svg>
        </span>
    @endif
    <span class="pbtn-spin" aria-hidden="true"></span>
</{{ $tag }}>
