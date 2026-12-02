<x-layouts::app title="Tableau de bord">
    @php
        $hour = (int) now('Europe/Paris')->format('G');
        $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first();
    @endphp
    <div class="mx-auto w-full max-w-7xl space-y-10">
        <x-page-header :eyebrow="ucfirst(now('Europe/Paris')->locale('fr')->translatedFormat('l j F Y'))" :title="($hour < 18 ? 'Bonjour' : 'Bonsoir').' '.$firstName" />

        {{-- What to do now --}}
        <section class="grid gap-4 lg:grid-cols-3 lg:items-start" aria-label="À faire maintenant">
            <div class="space-y-4 lg:col-span-2">
            <div class="panel flex flex-col gap-5">
                <div class="flex items-start gap-4">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-950 dark:text-blue-300"><flux:icon.inbox-stack aria-hidden="true" /></span>
                    <div class="min-w-0">
                        @if ($counts['to_sort'] > 0)
                            <h2 class="text-xl font-semibold tracking-[-0.014em]">{{ $counts['to_sort'] }} {{ $counts['to_sort'] > 1 ? 'articles vous attendent' : 'article vous attend' }}</h2>
                            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Retenus par l’IA, pas encore triés{{ $counts['today'] ? ', dont '.$counts['today'].' aujourd’hui' : '' }}. Gardez ce qui compte, écartez le reste.</p>
                        @else
                            <h2 class="text-xl font-semibold tracking-[-0.014em]">Tout est trié</h2>
                            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Les prochains articles retenus arriveront avec la prochaine collecte.</p>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($counts['to_sort'] > 0)<flux:button variant="primary" :href="route($counts['today'] ? 'articles.today' : 'articles.interesting')" wire:navigate icon-trailing="arrow-right">Commencer le tri</flux:button>@endif
                    @if ($counts['later'] > 0)<flux:button :href="route('articles.later')" wire:navigate icon="bookmark">{{ $counts['later'] }} à lire plus tard</flux:button>@endif
                    <flux:button variant="ghost" :href="route('articles.library')" wire:navigate>Ma bibliothèque · {{ $counts['library'] }}</flux:button>
                </div>
            </div>
                {{-- Key figures --}}
                <section aria-label="Indicateurs de veille" class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    @foreach ([
                        ['Collectés aujourd’hui', $stats['today'], $stats['week'].' cette semaine'],
                        ['Retenus par l’IA', $stats['interesting'], $stats['irrelevant'].' écartés'],
                        ['En attente d’analyse', $stats['pending'], $analyzed.' analysés au total'],
                        ['Sources actives', $sources, $collected.' articles en base'],
                    ] as [$label, $value, $hint])
                        <div class="stat">
                            <p class="stat-label">{{ $label }}</p>
                            <p class="stat-value">{{ number_format($value, 0, ',', ' ') }}</p>
                            <p class="mt-0.5 text-xs text-zinc-400">{{ $hint }}</p>
                        </div>
                    @endforeach
                </section>
            </div>

            <div class="panel flex flex-col gap-3 {{ $alerts->isNotEmpty() ? 'border-red-200 dark:border-red-900' : '' }}">
                <h2 class="flex items-center gap-2 font-semibold"><flux:icon.shield-exclamation variant="mini" class="{{ $alerts->isNotEmpty() ? 'text-red-600' : 'text-zinc-400' }}" aria-hidden="true" />Alertes de sécurité · 7 jours</h2>
                @forelse ($alerts as $alert)
                    <a href="{{ route('articles.show', $alert) }}" wire:navigate class="press -mx-2 block rounded-lg px-2 py-1.5 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                        <span class="line-clamp-2 text-sm font-medium leading-snug">{{ $alert->displayTitle() }}</span>
                        <span class="text-xs text-zinc-500">{{ $alert->source?->name }} · {{ $alert->published_at?->locale('fr')->diffForHumans() ?? 'date inconnue' }}</span>
                    </a>
                @empty
                    <p class="text-sm text-zinc-500">Aucune faille critique ni alerte du CERT-FR cette semaine.</p>
                @endforelse
            </div>
        </section>


        <section class="space-y-4">
            <div class="flex items-end justify-between gap-4">
                <h2 class="section-title">Derniers articles retenus</h2>
                <a href="{{ route('articles.interesting') }}" wire:navigate class="text-sm font-medium text-accent-content hover:underline">Tout voir</a>
            </div>
            <div class="tile-grid">
                @forelse($recent as $article)
                    <x-article-tile :article="$article" />
                @empty
                    <p class="panel-quiet text-sm text-zinc-500" style="grid-column:1/-1">Aucun article n’a encore été retenu. Ils apparaîtront ici après la première collecte.</p>
                @endforelse
            </div>
        </section>

        <section class="space-y-3">
            <h2 class="section-title">Domaines de veille</h2>
            <div class="flex flex-wrap gap-2">
                @forelse ($categories as $category)
                    <a href="{{ route('articles.all', ['category' => $category->id]) }}" wire:navigate class="press inline-flex items-center gap-2 rounded-full border border-zinc-200 bg-white px-3 py-1.5 text-sm hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:bg-zinc-800">
                        {{ $category->name }}<span class="text-xs tabular-nums text-zinc-400">{{ $category->articles_count }}</span>
                    </a>
                @empty
                    <p class="text-sm text-zinc-500">Aucune catégorie configurée.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts::app>
