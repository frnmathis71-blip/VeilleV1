<?php

namespace App\Livewire;

use App\Enums\RelevanceVerdict;
use App\Enums\ReviewDecision;
use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Models\ArticleReview;
use App\Models\Category;
use App\Models\RssSource;
use App\Services\WatchSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Articles extends Component
{
    use WithPagination;

    #[Locked]
    public string $mode = 'all';

    #[Url]
    public string $search = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $source = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $score = '';

    #[Url]
    public string $reading = '';

    #[Url]
    public string $decision = '';

    #[Url]
    public string $sort = 'newest';

    /**
     * Previous state of the last article sorted from the list, so the action can be undone.
     *
     * @var array{article_id: int, message: string, decision: string|null, decided_at: string|null, saved_for_later_at: string|null}|null
     */
    #[Locked]
    public ?array $undo = null;

    public function mount(): void
    {
        $this->mode = match (request()->route()?->getName()) {
            'articles.today' => 'today',
            'articles.interesting' => 'interesting',
            'articles.irrelevant' => 'irrelevant',
            'articles.later' => 'later',
            'articles.library' => 'library',
            default => 'all',
        };
        if ($this->mode === 'library' && ! request()->has('sort')) {
            $this->sort = 'decided'; // Latest additions to the library first.
        }
        if ($this->mode === 'today' && ! request()->has('sort')) {
            $this->sort = 'score'; // The best of the day first.
        }
    }

    /** Lists of articles still to sort: whatever the user has decided on or set aside leaves them. */
    public function hidesHandled(): bool
    {
        return in_array($this->mode, ['today', 'interesting'], true);
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    /** Filters other than the search and the sort order, for the « Filtres » counter. */
    public function activeFilters(): int
    {
        return count(array_filter([$this->category, $this->source, $this->from, $this->to, $this->score, $this->reading, $this->decision], fn (string $v): bool => $v !== ''));
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'category', 'source', 'from', 'to', 'score', 'reading', 'decision');
        $this->resetPage();
    }

    /**
     * Sorts an article without opening it: keep it in the library, drop it, or set it aside.
     * Choosing the state the article already has removes it (a second click undoes the first).
     */
    public function triage(int $articleId, string $action): void
    {
        abort_unless(in_array($action, ['relevant', 'rejected', 'later'], true), 422);
        $article = Article::findOrFail($articleId);
        $review = ArticleReview::firstOrNew(['article_id' => $article->id, 'user_id' => auth()->id()]);
        $this->undo = [
            'article_id' => $article->id,
            'decision' => $review->decision?->value,
            'decided_at' => $review->decided_at?->toIso8601String(),
            'saved_for_later_at' => $review->saved_for_later_at?->toIso8601String(),
            'message' => '',
        ];
        if ($action === 'later') {
            $review->saved_for_later_at = $review->saved_for_later_at ? null : Carbon::now();
            $message = $review->saved_for_later_at ? 'Mis de côté pour plus tard.' : 'Retiré de la liste de lecture.';
        } else {
            $clear = $review->decision?->value === $action;
            $review->decision = $clear ? null : ReviewDecision::from($action);
            $review->decided_at = $clear ? null : Carbon::now();
            $message = $clear ? 'Décision retirée.' : ($action === 'relevant' ? 'Ajouté à votre bibliothèque.' : 'Article écarté.');
        }
        $review->save();
        $this->undo['message'] = $message;
    }

    public function undoTriage(): void
    {
        if ($this->undo === null) {
            return;
        }
        $review = ArticleReview::firstOrNew(['article_id' => $this->undo['article_id'], 'user_id' => auth()->id()]);
        $review->decision = $this->undo['decision'] !== null ? ReviewDecision::from($this->undo['decision']) : null;
        $review->decided_at = $this->undo['decided_at'] !== null ? Carbon::parse($this->undo['decided_at']) : null;
        $review->saved_for_later_at = $this->undo['saved_for_later_at'] !== null ? Carbon::parse($this->undo['saved_for_later_at']) : null;
        $review->save();
        $this->undo = null;
    }

    /** The undo bar hides itself after a few seconds, unless another article was sorted meanwhile. */
    public function dismissUndo(int $articleId): void
    {
        if ($this->undo !== null && $this->undo['article_id'] === $articleId) {
            $this->undo = null;
        }
    }

    /** @return Builder<Article> */
    public function query(): Builder
    {
        $userId = auth()->id();
        $query = Article::with(['source', 'analysis', 'categories', 'reviews' => fn ($q) => $q->where('user_id', $userId)]);
        if ($this->mode === 'interesting' || $this->mode === 'today') {
            $query->withVerdict(RelevanceVerdict::Relevant);
        }
        if ($this->mode === 'today') {
            $startOfDay = now(WatchSettings::TIMEZONE)->startOfDay()->utc();
            $query->whereHas('analysis', fn ($q) => $q->where('analyzed_at', '>=', $startOfDay));
        }
        if ($this->hidesHandled()) {
            $query->whereDoesntHave('reviews', fn ($q) => $q->where('user_id', $userId)
                ->where(fn ($r) => $r->whereNotNull('decision')->orWhereNotNull('saved_for_later_at')));
        }
        if ($this->mode === 'later') {
            $query->whereHas('reviews', fn ($q) => $q->where('user_id', $userId)->whereNotNull('saved_for_later_at'));
        }
        if ($this->mode === 'irrelevant') {
            $query->withVerdict(RelevanceVerdict::Irrelevant);
        }
        if ($this->mode === 'library') {
            $query->whereHas('reviews', fn ($q) => $q->where('user_id', $userId)->where('decision', 'relevant'));
        }
        if ($this->search !== '') {
            $term = mb_substr($this->search, 0, 200);
            $query->where(fn ($q) => $q->where('title', 'like', '%'.$term.'%')->orWhere('description', 'like', '%'.$term.'%')
                ->orWhereHas('analysis', fn ($a) => $a->where('title_fr', 'like', '%'.$term.'%')->orWhere('summary', 'like', '%'.$term.'%')));
        }
        if (ctype_digit($this->category)) {
            $query->whereHas('categories', fn ($q) => $q->where('categories.id', $this->category));
        }
        if (ctype_digit($this->source)) {
            $query->where('rss_source_id', $this->source);
        }
        foreach (['from' => '>=', 'to' => '<='] as $property => $operator) {
            $value = $this->{$property};
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $query->whereDate('published_at', $operator, $value);
            }
        }
        if (ctype_digit($this->score)) {
            $query->whereHas('analysis', fn ($q) => $q->where('score', '>=', min(100, (int) $this->score)));
        }
        if ($this->reading === 'unread') {
            $query->whereDoesntHave('reviews', fn ($q) => $q->where('user_id', $userId)->whereNotNull('read_at'));
        } elseif ($this->reading === 'read' || $this->reading === 'later') {
            $query->whereHas('reviews', fn ($q) => $q->where('user_id', $userId)->whereNotNull($this->reading === 'read' ? 'read_at' : 'saved_for_later_at'));
        }
        if ($this->decision === 'pending') {
            $query->whereDoesntHave('reviews', fn ($q) => $q->where('user_id', $userId)->whereNotNull('decision'));
        } elseif (in_array($this->decision, ['relevant', 'rejected'], true)) {
            $query->whereHas('reviews', fn ($q) => $q->where('user_id', $userId)->where('decision', $this->decision));
        }
        if ($this->sort === 'score') {
            $query->orderByDesc(ArticleAnalysis::select('score')->whereColumn('article_id', 'articles.id')->limit(1));
        } elseif ($this->sort === 'processed') {
            $query->orderByDesc(ArticleAnalysis::select('analyzed_at')->whereColumn('article_id', 'articles.id')->limit(1));
        } elseif ($this->sort === 'decided') {
            $query->orderByDesc(ArticleReview::select('decided_at')->whereColumn('article_id', 'articles.id')->where('user_id', $userId)->limit(1));
        } else {
            $query->orderBy('published_at', $this->sort === 'oldest' ? 'asc' : 'desc');
        }

        return $query->orderByDesc('articles.id');
    }

    public function render(): View
    {
        $title = match ($this->mode) {
            'today' => 'Pertinents du jour', 'interesting' => 'À trier', 'irrelevant' => 'Écartés par l’IA',
            'later' => 'À lire plus tard', 'library' => 'Ma bibliothèque', default => 'Tous les articles'
        };

        return view('livewire.articles', [
            'articles' => $this->query()->paginate(12),
            'categories' => Category::orderBy('name')->get(),
            'sources' => RssSource::withTrashed()->orderBy('name')->get(),
            'title' => $title,
        ])->layout('layouts.app', ['title' => $title]);
    }
}
