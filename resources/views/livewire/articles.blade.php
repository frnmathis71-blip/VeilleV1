@php
    $lede = match ($mode) {
        'library' => 'Les articles que vous avez gardés. Exportez-les en PDF pour votre dossier de veille.',
        'today' => 'Les articles retenus par l’IA aujourd’hui, les meilleurs en premier. Gardez, écartez ou mettez de côté : ils quittent la liste.',
        'interesting' => 'Les articles retenus par l’IA qu’il vous reste à trier. Gardez, écartez ou mettez de côté : ils quittent la liste.',
        'later' => 'Les articles que vous avez mis de côté pour les lire plus tard.',
        'irrelevant' => 'Les articles que l’IA a écartés. Gardez-en un pour le repêcher dans votre bibliothèque. Ils sont supprimés automatiquement après la durée de conservation configurée.',
        default => 'Tous les articles collectés, retenus ou non par l’IA.',
    };
    $filters = $this->activeFilters();
@endphp
<div class="mx-auto w-full max-w-7xl space-y-6">
    <x-page-header :eyebrow="in_array($mode, ['all', 'irrelevant'], true) ? 'Explorer' : 'Lecture'" :title="$title" :lede="$lede" />

    <div x-data="{ open: {{ $filters > 0 ? 'true' : 'false' }} }" class="space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <div class="min-w-0 flex-1 basis-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher un sujet, une technologie, une CVE…" aria-label="Rechercher" clearable />
            </div>
            <div class="w-44">
                <flux:select wire:model.live="sort" aria-label="Trier par">
                    <option value="newest">Plus récents</option><option value="oldest">Plus anciens</option><option value="score">Meilleur score</option><option value="processed">Dernier traitement</option>@if($mode === 'library')<option value="decided">Ajout à la bibliothèque</option>@endif
                </flux:select>
            </div>
            <flux:button icon="funnel" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-controls="article-filters">
                Filtres @if($filters > 0)<span class="ms-1 rounded-full bg-accent px-1.5 text-xs font-semibold text-white">{{ $filters }}</span>@endif
            </flux:button>
            @if($filters > 0 || $search !== '')<flux:button variant="ghost" wire:click="resetFilters">Effacer</flux:button>@endif
        </div>
        <section id="article-filters" x-show="open" x-cloak x-transition.opacity.duration.150ms class="panel grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Filtres des articles">
            <flux:select wire:model.live="category" label="Catégorie"><option value="">Toutes</option>@foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach</flux:select>
            <flux:select wire:model.live="source" label="Source"><option value="">Toutes</option>@foreach($sources as $rss)<option value="{{ $rss->id }}">{{ $rss->name }}</option>@endforeach</flux:select>
            <flux:input wire:model.live="from" label="Publié depuis" type="date" />
            <flux:input wire:model.live="to" label="Publié jusqu’au" type="date" />
            <flux:input wire:model.live.debounce.400ms="score" label="Score minimum" type="number" min="0" max="100" />
            <flux:select wire:model.live="reading" label="Lecture"><option value="">Tous</option><option value="unread">Non lus</option><option value="read">Lus</option><option value="later">À lire plus tard</option></flux:select>
            @if(! in_array($mode, ['library', 'today', 'interesting'], true))<flux:select wire:model.live="decision" label="Ma décision"><option value="">Toutes</option><option value="pending">En attente</option><option value="relevant">Gardés</option><option value="rejected">Écartés</option></flux:select>@endif
        </section>
    </div>

    @if($mode === 'library')
        <form method="GET" action="{{ route('articles.export') }}" class="panel-quiet flex flex-wrap items-end gap-4">
            <div class="w-full space-y-1"><h2 class="font-semibold">Exporter mon dossier de veille</h2><p class="text-xs text-zinc-500">Tous vos articles gardés sur cette période, sans les autres filtres de la liste. 100 articles au maximum.</p></div>
            <flux:input name="from" type="date" label="Publiés depuis" />
            <flux:input name="to" type="date" label="Jusqu’au" />
            <flux:button type="submit" variant="primary" icon="arrow-down-tray">Exporter en PDF</flux:button>
        </form>
    @endif

    <div class="flex items-center justify-between text-sm text-zinc-500">
        <p>{{ $articles->total() }} {{ $articles->total() > 1 ? 'articles' : 'article' }}</p>
        <p wire:loading.delay class="text-xs">Mise à jour…</p>
    </div>
    <div class="tile-grid" wire:loading.class.delay="opacity-60">
        @forelse($articles as $article)
            <x-article-tile :article="$article" :actions="true" wire:key="article-{{ $article->id }}" />
        @empty
            <div class="panel-quiet flex flex-col items-center gap-2 py-14 text-center" style="grid-column:1/-1">
                <flux:icon.inbox variant="outline" class="size-10 text-zinc-300 dark:text-zinc-600" aria-hidden="true" />
                <h2 class="section-title">{{ in_array($mode, ['today', 'interesting'], true) && $filters === 0 && $search === '' ? 'Tout est trié' : 'Aucun article à afficher' }}</h2>
                <p class="max-w-md text-sm text-zinc-500">{{ match (true) {
                    $filters > 0 || $search !== '' => 'Aucun article ne correspond à ces filtres.',
                    $mode === 'irrelevant' => 'Aucun article écarté par l’IA pour le moment.',
                    in_array($mode, ['today', 'interesting'], true) => 'Les prochains articles retenus arriveront avec la prochaine collecte.',
                    default => 'Lancez une collecte depuis la page Collectes.',
                } }}</p>
                @if($filters > 0 || $search !== '')<flux:button size="sm" wire:click="resetFilters" class="mt-2">Effacer les filtres</flux:button>@endif
            </div>
        @endforelse
    </div>
    {{ $articles->links() }}

    @if($undo)
        <div class="pointer-events-none fixed inset-x-0 bottom-6 z-30 flex justify-center px-4" wire:key="undo-{{ $undo['article_id'] }}-{{ md5($undo['message']) }}"
             x-data x-init="setTimeout(() => $wire.dismissUndo({{ $undo['article_id'] }}), 6000)">
            <div class="float-bar rise-in pointer-events-auto" role="status">
                <span>{{ $undo['message'] }}</span>
                <button type="button" class="press rounded-full bg-white/15 px-3 py-1 font-medium hover:bg-white/25" wire:click="undoTriage">Annuler</button>
            </div>
        </div>
    @endif
</div>
