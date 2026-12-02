@props(['title', 'eyebrow' => null, 'lede' => null])
<header {{ $attributes->class('flex flex-wrap items-end justify-between gap-x-6 gap-y-4') }}>
    <div class="min-w-0 space-y-2">
        @if ($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endif
        <h1 class="page-title">{{ $title }}</h1>
        @if ($lede)<p class="lede">{{ $lede }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</header>
