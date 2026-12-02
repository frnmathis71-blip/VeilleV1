@php
    $when = fn ($date) => $date->timezone('Europe/Paris')->format('d/m/Y à H:i');
    $analysis = $article->analysis;
    $byAi = $analysis?->method === 'gemini';
    $criteriaLabels = ['novelty' => 'Nouveauté', 'importance' => 'Importance', 'impact' => 'Impact estimé', 'usefulness' => 'Utilité', 'originality' => 'Originalité', 'reliability' => 'Fiabilité de la source', 'freshness' => 'Actualité'];
    $decision = $review->decision?->value;
@endphp
<div class="mx-auto w-full max-w-6xl space-y-6">
    <a href="{{ $backUrl }}" wire:navigate class="press -ms-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-medium text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:hover:bg-zinc-800 dark:hover:text-white">
        <flux:icon.chevron-left variant="micro" aria-hidden="true" />Retour
    </a>

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <article class="min-w-0 space-y-6">
            <header class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    @if($analysis?->verdict)<x-verdict-badge :verdict="$analysis->verdict" />@endif
                    <span class="chip chip-accent">Score : {{ $analysis?->score ?? 'En attente' }}</span>
                    @if($analysis?->isAlert())<span class="chip chip-alert"><flux:icon.shield-exclamation variant="micro" aria-hidden="true" />Alerte sécurité</span>@endif
                    @foreach($article->categories as $cat)<a href="{{ route('articles.all', ['category' => $cat->id]) }}" wire:navigate class="chip hover:bg-zinc-200 dark:hover:bg-zinc-700">{{ $cat->name }}</a>@endforeach
                </div>
                <h1 class="text-[1.75rem] leading-[1.15] font-semibold tracking-[-0.022em] sm:text-[2.25rem]">{{ $article->displayTitle() }}</h1>
                @if ($article->isTitleTranslated())<p class="text-sm text-zinc-500" lang="{{ $article->language ?: 'en' }}">Titre original : {{ $article->title }}</p>@endif
                <p class="text-sm text-zinc-500">
                    <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $article->source?->name }}</span>
                    · Publié le {{ $article->published_at ? $when($article->published_at) : 'date inconnue' }}
                    @if($article->collected_at)· Collecté le {{ $when($article->collected_at) }}@endif
                    · {{ $analysis?->analyzed_at ? 'Traité le '.$when($analysis->analyzed_at) : 'Analyse en attente' }}
                </p>
            </header>

            @if($article->image_url)<img src="{{ $article->image_url }}" alt="" referrerpolicy="no-referrer" class="w-full rounded-2xl object-cover" style="max-height:22rem;width:100%;object-fit:cover" x-data x-on:error="$el.remove()" />@endif

            <section class="space-y-2">
                <h2 class="section-title">{{ $byAi ? 'Résumé' : 'Extrait de l’article' }}</h2>
                <p class="max-w-prose whitespace-pre-line text-[1.0625rem] leading-relaxed text-zinc-800 dark:text-zinc-200">{{ $analysis?->summary ?? $article->description }}</p>
                <p class="text-xs text-zinc-500">{{ $byAi ? 'Résumé rédigé par Gemini à partir du seul extrait fourni par le flux ; vérifiez sur l’article original.' : 'Extrait du flux dans sa langue d’origine ; aucune traduction automatique n’est effectuée.' }}</p>
            </section>

            <a class="press inline-flex items-center gap-2 rounded-xl bg-accent px-4 py-2.5 font-medium text-white shadow-sm hover:bg-blue-700" href="{{ $article->url }}" target="_blank" rel="noopener noreferrer">
                Lire l’article original <flux:icon.arrow-top-right-on-square variant="micro" aria-hidden="true" />
            </a>

            @if($article->analysis_status->value !== 'completed' && $article->analysis_error)<p class="notice" role="status">Analyse en attente : {{ $article->analysis_error }}</p>@endif

            @if($analysis)
                <section class="panel-quiet space-y-4">
                    <div class="space-y-1.5">
                        <h2 class="section-title">{{ $byAi ? 'Pourquoi ce verdict ?' : 'Pourquoi ce score ?' }}</h2>
                        <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $analysis->explanation }}</p>
                    </div>
                    @if($analysis->criteria_scores)
                        <dl class="grid gap-x-8 gap-y-3 sm:grid-cols-2">
                            @foreach($analysis->criteria_scores as $key => $value)
                                <div>
                                    <div class="flex justify-between text-sm"><dt class="text-zinc-600 dark:text-zinc-400">{{ $criteriaLabels[$key] ?? $key }}</dt><dd class="font-medium tabular-nums">{{ $value }}/100</dd></div>
                                    <div class="meter mt-1.5" aria-hidden="true"><span style="width: {{ max(0, min(100, (int) $value)) }}%"></span></div>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                    <p class="text-xs text-zinc-500">{{ $byAi ? 'Analyse IA' : 'Analyse locale' }} · {{ $analysis->rules_version }} · {{ $analysis->analyzed_at->timezone('Europe/Paris')->format('d/m/Y H:i') }}</p>
                </section>
            @endif
        </article>

        <aside class="lg:sticky lg:top-6 lg:self-start" aria-labelledby="decision-title">
            <section class="panel space-y-5">
                <div class="space-y-1">
                    <h2 id="decision-title" class="font-semibold">Votre décision</h2>
                    <p class="text-sm text-zinc-500">{{ match($decision) { 'relevant' => 'Pertinent : dans votre bibliothèque', 'rejected' => 'Non pertinent', default => 'En attente de décision' } }} · {{ $review->read_at ? 'Lu' : 'Non lu' }}</p>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <flux:button :variant="$decision === 'relevant' ? 'primary' : 'outline'" icon="check" wire:click="decide('{{ $decision === 'relevant' ? 'clear' : 'relevant' }}')" aria-pressed="{{ $decision === 'relevant' ? 'true' : 'false' }}">Pertinent</flux:button>
                    <flux:button :variant="$decision === 'rejected' ? 'filled' : 'outline'" icon="x-mark" wire:click="decide('{{ $decision === 'rejected' ? 'clear' : 'rejected' }}')" aria-pressed="{{ $decision === 'rejected' ? 'true' : 'false' }}">Non pertinent</flux:button>
                    <flux:button class="col-span-2" icon="bookmark" :variant="$review->saved_for_later_at ? 'filled' : 'outline'" wire:click="toggleLater">{{ $review->saved_for_later_at ? 'Retirer de ma liste de lecture' : 'À lire plus tard' }}</flux:button>
                    @unless($review->read_at)<flux:button class="col-span-2" variant="ghost" icon="eye" wire:click="markRead">Marquer comme lu</flux:button>@endunless
                </div>
                <p class="text-xs leading-relaxed text-zinc-500">Le verdict de l’IA ne décide pas pour vous : « Pertinent » ajoute l’article à votre bibliothèque, même s’il a été écarté.</p>
                @if($review->decision && $review->decided_at || $review->read_at || $review->saved_for_later_at)
                    <ul class="space-y-1 border-t border-zinc-100 pt-4 text-xs text-zinc-500 dark:border-zinc-800">
                        @if($review->decision && $review->decided_at)<li>{{ $review->decision->value === 'relevant' ? 'Ajouté à votre bibliothèque' : 'Marqué non pertinent' }} le {{ $when($review->decided_at) }}</li>@endif
                        @if($review->read_at)<li>Lu le {{ $when($review->read_at) }}</li>@endif
                        @if($review->saved_for_later_at)<li>Ajouté à la liste de lecture le {{ $when($review->saved_for_later_at) }}</li>@endif
                    </ul>
                @endif
                <form wire:submit="saveNote" class="space-y-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                    <flux:textarea wire:model="note" label="Note personnelle" rows="4" placeholder="Ce que vous en retenez, pour votre dossier…" />
                    <flux:button type="submit" size="sm">Enregistrer ma note</flux:button>
                </form>
                @if($message)<p class="text-sm font-medium text-emerald-700 dark:text-emerald-400" role="status">{{ $message }}</p>@endif
            </section>
        </aside>
    </div>
</div>
