@props(['article', 'actions' => false])
@php
    $analysis = $article->analysis;
    $score = $analysis?->score;
    $scoreClass = match (true) {
        $analysis === null => 'score-pending',
        $analysis->verdict === \App\Enums\RelevanceVerdict::Relevant => 'score-relevant',
        default => 'score-irrelevant',
    };
    $alert = $analysis?->isAlert() ?? false;
    $category = $article->categories->first();
    // Colour band used when the feed gives no image, or when the publisher refuses to serve it.
    $palettes = [
        ['#2563eb', '#4338ca'], ['#0891b2', '#1d4ed8'], ['#7c3aed', '#a21caf'], ['#059669', '#0f766e'],
        ['#f59e0b', '#ea580c'], ['#e11d48', '#be185d'], ['#0ea5e9', '#0e7490'], ['#475569', '#27272a'],
    ];
    $palette = $palettes[crc32($category->slug ?? (string) $article->rss_source_id) % count($palettes)];
    $url = route('articles.show', $article);
    // Personal review of the current user, when the list loaded it.
    $review = $article->relationLoaded('reviews') ? $article->reviews->firstWhere('user_id', auth()->id()) : null;
    $when = fn ($date) => $date->timezone('Europe/Paris')->format('d/m/Y \à H:i');
    $published = $article->published_at;
    $summary = $analysis?->summary ?: $article->description;
@endphp
<article {{ $attributes->class(['tile group', 'tile-alert' => $alert]) }}>
    <div class="relative overflow-hidden bg-zinc-100 dark:bg-zinc-800" x-data="{ broken: {{ $article->image_url ? 'false' : 'true' }} }"
         :style="broken ? 'aspect-ratio:auto;height:.375rem' : 'aspect-ratio:16/9'" style="{{ $article->image_url ? 'aspect-ratio:16/9' : 'height:.375rem' }}">
        @if ($article->image_url)
            <img src="{{ $article->image_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" x-show="! broken" x-on:error="broken = true"
                 class="h-full w-full object-cover transition duration-500 ease-out group-hover:scale-[1.03]" style="width:100%;height:100%;object-fit:cover" />
        @endif
        <div x-show="broken" @if ($article->image_url) x-cloak @endif class="absolute inset-0" style="background:linear-gradient(90deg, {{ $palette[0] }}, {{ $palette[1] }})"></div>
    </div>
    <div class="flex flex-1 flex-col gap-2.5 p-4">
        <div class="flex items-center gap-2">
            <span class="score {{ $scoreClass }}" title="{{ $score === null ? 'Analyse en attente' : 'Note attribuée par l’analyse' }}">{{ $score === null ? 'En attente' : $score.'/100' }}</span>
            @if ($alert)<span class="chip chip-alert"><flux:icon.shield-exclamation variant="micro" aria-hidden="true" />Alerte sécurité</span>@endif
            <span class="ms-auto truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $category->name ?? '' }}</span>
        </div>
        <h2 class="line-clamp-3 text-[0.9375rem] font-semibold leading-snug tracking-[-0.01em]" title="{{ $article->isTitleTranslated() ? 'Titre original : '.$article->title : $article->title }}">
            <a href="{{ $url }}" wire:navigate class="tile-link focus:outline-none">{{ $article->displayTitle() }}</a>
        </h2>
        @if ($summary)
            <p class="line-clamp-2 text-sm leading-relaxed text-zinc-500 dark:text-zinc-400">{{ \Illuminate\Support\Str::limit(strip_tags($summary), 220) }}</p>
        @endif
        <p class="mt-auto pt-1 text-xs text-zinc-500 dark:text-zinc-400">
            <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $article->source?->name }}</span>
            · <time @if ($published) datetime="{{ $published->toIso8601String() }}" title="Publié le {{ $when($published) }}" @endif>{{ $published ? $published->locale('fr')->diffForHumans() : 'Date inconnue' }}</time>
        </p>
        <ul class="sr-only">
            <li>{{ $analysis?->analyzed_at ? 'Traité le '.$when($analysis->analyzed_at) : 'Analyse en attente' }}</li>
        </ul>
        @if ($review?->decision && $review->decided_at)
            <p class="text-xs font-medium {{ $review->decision->value === 'relevant' ? 'text-emerald-700 dark:text-emerald-400' : 'text-zinc-500' }}">{{ $review->decision->value === 'relevant' ? 'Ajouté à la bibliothèque' : 'Marqué non pertinent' }} le {{ $when($review->decided_at) }}</p>
        @endif
    </div>
    @if ($actions)
        <div class="tile-actions flex gap-1 border-t border-zinc-100 p-1.5 dark:border-zinc-800" role="group" aria-label="Trier cet article">
            <button type="button" class="triage triage-keep" aria-pressed="{{ $review?->decision?->value === 'relevant' ? 'true' : 'false' }}" wire:click="triage({{ $article->id }}, 'relevant')" title="Ajouter à ma bibliothèque">
                <flux:icon.check variant="micro" aria-hidden="true" />Garder
            </button>
            <button type="button" class="triage" aria-pressed="{{ $review?->decision?->value === 'rejected' ? 'true' : 'false' }}" wire:click="triage({{ $article->id }}, 'rejected')" title="Marquer comme non pertinent">
                <flux:icon.x-mark variant="micro" aria-hidden="true" />Écarter
            </button>
            <button type="button" class="triage" aria-pressed="{{ $review?->saved_for_later_at ? 'true' : 'false' }}" wire:click="triage({{ $article->id }}, 'later')" title="À lire plus tard">
                <flux:icon.bookmark variant="micro" aria-hidden="true" />Plus tard
            </button>
        </div>
    @else
        <a href="{{ $url }}" wire:navigate class="sr-only">Consulter</a>
    @endif
</article>
