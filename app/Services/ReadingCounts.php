<?php

namespace App\Services;

use App\Enums\RelevanceVerdict;
use App\Models\Article;
use App\Models\ArticleReview;
use Illuminate\Database\Eloquent\Builder;

/** Numbers shown next to the navigation entries: what is waiting for the user. */
class ReadingCounts
{
    /** @return array{today: int, to_sort: int, later: int, library: int} */
    public function for(int $userId): array
    {
        $unsorted = fn (): Builder => Article::withVerdict(RelevanceVerdict::Relevant)
            ->whereDoesntHave('reviews', fn ($q) => $q->where('user_id', $userId)
                ->where(fn ($r) => $r->whereNotNull('decision')->orWhereNotNull('saved_for_later_at')));
        $reviews = ArticleReview::where('user_id', $userId);

        return [
            'today' => $unsorted()->whereHas('analysis', fn ($q) => $q->where('analyzed_at', '>=', now(WatchSettings::TIMEZONE)->startOfDay()->utc()))->count(),
            'to_sort' => $unsorted()->count(),
            'later' => (clone $reviews)->whereNotNull('saved_for_later_at')->count(),
            'library' => (clone $reviews)->where('decision', 'relevant')->count(),
        ];
    }
}
