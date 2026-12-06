<?php

namespace App\Services\Analysis;

use App\Models\Article;
use Carbon\CarbonInterface;

/** Scoring rules shared by every analyzer, so the configured weights mean the same thing everywhere. */
class Scoring
{
    /** Start of the explanation of every article kept by the alert rule; the interface looks for it. */
    public const ALERT_PREFIX = 'Retenu d’office';

    public static function freshness(?CarbonInterface $publishedAt): int
    {
        $age = $publishedAt ? max(0, $publishedAt->diffInDays(now(), false)) : null;

        return $age === null ? 30 : ($age <= 2 ? 100 : ($age <= 7 ? 70 : ($age <= 30 ? 40 : 10)));
    }

    /**
     * @param  array<string, int>  $criteria
     * @param  array<string, int|string>  $weights
     */
    public static function weighted(array $criteria, array $weights): int
    {
        $total = max(1, array_sum($weights));
        $score = 0;
        foreach ($criteria as $key => $value) {
            // Weights saved from the settings form arrive as numeric strings.
            $score += $value * (int) ($weights[$key] ?? 0) / $total;
        }

        return min(100, max(0, (int) round($score)));
    }

    /**
     * @param  array<int, string>|string  $words  comma separated string or list
     * @return list<string> the words found in the text, as whole words
     */
    public static function matches(string $text, array|string $words): array
    {
        $text = mb_strtolower($text);
        $words = is_string($words) ? explode(',', $words) : $words;

        return array_values(array_filter(array_map(fn (string $w): string => mb_strtolower(trim($w)), $words), static fn (string $word): bool => $word !== ''
            && preg_match('/(?<![\pL\pN])'.preg_quote($word, '/').'(?![\pL\pN])/u', $text) === 1));
    }

    /**
     * Security alerts that must never be missed, whatever the AI score:
     * every article of a source marked "alerte prioritaire" (CERT-FR alerts…), and any vulnerability
     * that is severe (critical, zero-day, actively exploited…) or touches one of the watched technologies.
     *
     * @param  array<string, mixed>  $settings
     * @return string|null why the article is kept, or null when it is not an alert
     */
    public static function criticalAlert(Article $article, array $settings): ?string
    {
        $maxAge = (int) ($settings['max_age_days'] ?? config('watch.defaults.max_age_days'));
        if ($maxAge > 0 && $article->published_at?->lt(now()->subDays($maxAge))) {
            return null; // An old alert (or an old one updated in place) is not news any more.
        }
        if ($article->source?->always_relevant) {
            return 'Retenu d’office : source d’alerte prioritaire ('.$article->source->name.').';
        }
        $text = $article->title.' '.$article->description;
        $cve = preg_match('/\bCVE-\d{4}-\d{4,7}\b/i', $text, $id) === 1 ? strtoupper($id[0]) : null;
        // The flaw must be the subject of the article (named in its title), not a word of a marketing post.
        if ($cve === null && self::matches($article->title, config('watch.alerts.vulnerability', [])) === []) {
            return null;
        }
        $subject = $cve ?? 'vulnérabilité';
        if ($severity = self::matches($text, config('watch.alerts.severity', []))) {
            return 'Retenu d’office : alerte de sécurité ('.$subject.', « '.$severity[0].' »).';
        }
        $watched = $settings['watched_technologies'] ?? config('watch.defaults.watched_technologies');
        if ($stack = self::matches($text, (string) $watched)) {
            return 'Retenu d’office : '.$subject.' concernant une technologie surveillée (« '.$stack[0].' »).';
        }

        return null;
    }
}
