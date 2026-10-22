@props(['count' => 0, 'waiting' => false])

{{-- Naviqasiya nişanı ({@see \App\Services\Portal\PortalBadges}). 0-da render
     olunmur, 9-dan yuxarı «9+». Rəng çatın oxunmamış nöqtəsi ilə eynidir —
     müştəri üçün «yeni nəsə var» siqnalı portal boyu bir görünüşdədir. --}}
@php $label = \App\Services\Portal\PortalBadges::label((int) $count); @endphp

@if ($label !== null)
    <span data-portal-badge="{{ $label }}"
          {{ $attributes->class('inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-pill bg-danger px-1.5 text-[11px] font-bold leading-none text-white') }}
          title="{{ t($waiting ? 'portal.badge_waiting' : 'portal.badge_new', ['count' => $label]) }}">
        <span aria-hidden="true">{{ $label }}</span>
        <span class="sr-only">{{ t($waiting ? 'portal.badge_waiting' : 'portal.badge_new', ['count' => $label]) }}</span>
    </span>
@endif
