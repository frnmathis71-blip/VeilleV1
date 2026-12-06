<?php

namespace App\Services\Analysis;

use App\Contracts\ArticleAnalyzer;
use App\Enums\AnalysisStatus;
use App\Enums\RelevanceVerdict;
use App\Models\Article;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LocalAnalyzer implements ArticleAnalyzer
{
    public const VERSION = 'local-1.0';

    /** @param array<string, mixed> $settings */
    public function analyze(Article $article, array $settings): void
    {
        if ($article->analysis_status === AnalysisStatus::Completed && $article->analysis()->exists()) {
            return;
        }
        $text = mb_strtolower($article->title.' '.$article->description);
        $categories = [];
        foreach (Category::where('is_monitored', true)->get() as $category) {
            $words = $category->keywords ?: config('watch.keywords.'.$category->slug, []);
            if ($this->hits($text, $words) > 0) {
                $categories[] = $category->id;
            }
        }
        $priority = $this->hits($text, explode(',', $settings['priority_keywords']));
        $excluded = $this->hits($text, explode(',', $settings['excluded_keywords'])) > 0;
        $criteria = [
            'novelty' => min(100, 25 + 25 * $this->hits($text, ['nouveau', 'nouvelle', 'annonce', 'launch', 'release', 'introduc', 'dévoile', 'breakthrough'])),
            'importance' => min(100, 30 + 25 * $this->hits($text, ['majeur', 'critical', 'critique', 'vulnerability', 'mondial', 'million', 'first', 'premier'])),
            'impact' => min(100, 20 + 20 * count($categories)),
            'usefulness' => min(100, 25 + 20 * $priority + 15 * $this->hits($text, ['developer', 'développeur', 'tutorial', 'guide', 'open source', 'framework'])),
            'originality' => 50, // Unknown without comparing reporting: explicitly neutral.
            'reliability' => $article->source->reliability,
            'freshness' => Scoring::freshness($article->published_at),
        ];
        $score = $excluded ? 0 : Scoring::weighted($criteria, $settings['weights']);
        $summary = Str::limit($article->description ?: $article->title, 650);
        $explanation = $excluded ? 'Un mot-clé exclu a été détecté.' : count($categories).' catégorie(s) détectée(s), '.$priority.' mot(s)-clé(s) prioritaire(s).';
        $explanation .= ' Score heuristique local ; originalité non évaluée (valeur neutre).';
        if ($article->published_at === null) {
            $explanation .= ' Date de publication inconnue.';
        }
        $threshold = (int) ($settings['threshold'] ?? config('watch.defaults.threshold'));
        $alert = $excluded ? null : Scoring::criticalAlert($article, $settings);
        if ($alert !== null) {
            $score = max($score, $threshold);
            $explanation = $alert.' '.$explanation;
        }
        DB::transaction(function () use ($article, $settings, $criteria, $score, $summary, $explanation, $categories, $threshold): void {
            $article->analysis()->updateOrCreate(['article_id' => $article->id], [
                'score' => $score,
                'verdict' => $score >= $threshold ? RelevanceVerdict::Relevant : RelevanceVerdict::Irrelevant,
                'summary' => $summary, 'summary_language' => $article->language,
                'explanation' => $explanation, 'criteria_scores' => $criteria, 'method' => 'local',
                'rules_version' => self::VERSION, 'configuration_hash' => hash('sha256', json_encode($settings, JSON_THROW_ON_ERROR)),
                'analyzed_at' => now(),
            ]);
            $article->categories()->sync($categories);
            $article->update(['analysis_status' => AnalysisStatus::Completed, 'analysis_error' => null]);
        });
    }

    /** @param array<int, string> $words */
    private function hits(string $text, array $words): int
    {
        return count(Scoring::matches($text, $words));
    }
}
