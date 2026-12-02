<?php

namespace App\Services;

use App\Console\Commands\HourlyWatch;
use App\Enums\AnalysisStatus;
use App\Models\Article;
use App\Models\RssSource;
use App\Models\Setting;
use App\Services\Collection\Collector;
use Carbon\CarbonImmutable;

/**
 * Problems that silently stop the watch (failing feed, AI paused, cron not running),
 * shown at the top of every page so they are noticed the same day.
 */
class WatchHealth
{
    /** @return list<array{level: string, message: string, link: string|null}> */
    public function warnings(): array
    {
        $warnings = [];
        $sources = route('sources');

        $at = Setting::where('key', HourlyWatch::HEARTBEAT_KEY)->first()?->value['at'] ?? null;
        $lastCron = is_string($at) ? CarbonImmutable::parse($at) : null;
        if (app(WatchSettings::class)->all()['enabled'] && ($lastCron === null || $lastCron->lt(now()->subHours(2)))) {
            $warnings[] = ['level' => 'error', 'link' => route('history'), 'message' => $lastCron === null
                ? 'La tâche planifiée (cron) n’a encore jamais été exécutée : aucune collecte automatique n’a lieu.'
                : 'La tâche planifiée (cron) ne s’est pas exécutée depuis le '.$lastCron->timezone(WatchSettings::TIMEZONE)->format('d/m/Y à H:i').' : les collectes automatiques sont arrêtées.'];
        }

        if (config('watch.analyzer') !== 'local' && blank(config('services.gemini.key'))) {
            $warnings[] = ['level' => 'error', 'link' => route('watch.settings'), 'message' => 'GEMINI_API_KEY est vide dans le fichier .env : les articles collectés ne sont pas analysés.'];
        } elseif ($pause = app(Collector::class)->analyzerPausedUntil()) {
            $warnings[] = ['level' => 'warning', 'link' => route('history'), 'message' => 'Analyse par l’IA en pause jusqu’à '.$pause->timezone(WatchSettings::TIMEZONE)->format('H:i').' (quota Gemini atteint ou service indisponible).'];
        }
        $waiting = Article::where('analysis_status', '!=', AnalysisStatus::Completed->value)->whereNotNull('analysis_error')->count();
        if ($waiting >= 20) {
            $error = Article::where('analysis_status', '!=', AnalysisStatus::Completed->value)->whereNotNull('analysis_error')->latest('id')->value('analysis_error');
            $warnings[] = ['level' => 'warning', 'link' => route('history'), 'message' => $waiting.' articles attendent une analyse après une erreur. Dernière erreur : '.mb_strimwidth((string) $error, 0, 160, '…')];
        }

        $failing = RssSource::where('active', true)->where(fn ($q) => $q->whereNotNull('last_error')->where('last_error', '!=', '')
            // A source that has not been read for two days is broken even without a recorded error.
            ->orWhere(fn ($stale) => $stale->whereNotNull('last_attempt_at')->where(fn ($s) => $s->whereNull('last_success_at')->orWhere('last_success_at', '<', now()->subDays(2)))))
            ->orderBy('name')->get(['name', 'last_error']);
        if ($failing->isNotEmpty()) {
            $names = $failing->take(5)->map(fn (RssSource $s): string => $s->name.($s->last_error ? ' ('.mb_strimwidth($s->last_error, 0, 80, '…').')' : ''))->implode(', ');
            $warnings[] = ['level' => 'warning', 'link' => $sources, 'message' => $failing->count().' source(s) ne sont plus lues : '.$names.($failing->count() > 5 ? '…' : '').'.'];
        }

        return $warnings;
    }
}
