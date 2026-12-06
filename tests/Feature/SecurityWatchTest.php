<?php

use App\Console\Commands\HourlyWatch;
use App\Enums\RelevanceVerdict;
use App\Models\Article;
use App\Models\RssSource;
use App\Models\Setting;
use App\Models\User;
use App\Services\Analysis\LocalAnalyzer;
use App\Services\Collection\Collector;
use App\Services\Feeds\FeedFetcher;
use App\Services\WatchSettings;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SourceSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['watch.analyzer' => 'gemini', 'services.gemini.key' => 'test-key', 'services.gemini.per_minute' => 100, 'watch.preview_images' => false]);
    $this->seed(CategorySeeder::class);
});

function securityFeed(array $items): string
{
    $xml = '';
    foreach ($items as $key => [$title, $description]) {
        $xml .= '<item><title>'.$title.'</title><link>https://example.com/'.$key.'</link><guid>'.$key.'</guid><description>'.$description.'</description></item>';
    }

    return '<?xml version="1.0"?><rss version="2.0"><channel><title>T</title><link>https://example.com</link><description>d</description>'.$xml.'</channel></rss>';
}

/** Gemini judges everything as uninteresting: only the alert rule can keep an article. */
function fakeLukewarmGemini(bool $alreadyCovered = false): void
{
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
        'title_fr' => 't', 'summary' => 'Résumé.', 'reason' => 'Peu d’intérêt.', 'relevant' => false, 'already_covered' => $alreadyCovered, 'score' => 30,
        'categories' => [], 'criteria' => ['novelty' => 30, 'importance' => 30, 'impact' => 30, 'usefulness' => 30, 'originality' => 30],
    ])]]], 'finishReason' => 'STOP']]])]);
}

function collectOnce(): void
{
    $collector = app(Collector::class);
    $collector->request();
    $collector->process();
}

test('critical vulnerabilities and flaws in watched technologies are kept whatever the score', function () {
    RssSource::create(['name' => 'Sécu', 'url' => 'https://example.com/feed', 'url_hash' => hash('sha256', 'x'), 'active' => true, 'reliability' => 50]);
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->andReturn(securityFeed([
        'php' => ['Faille dans PHP-FPM', 'La CVE-2026-12345 permet de prendre la main sur un serveur.'],
        'zero' => ['Chrome zero-day actively exploited', 'Google patches a vulnerability exploited in the wild.'],
        'other' => ['Vulnérabilité dans un routeur grand public', 'Un correctif est disponible.'],
        'news' => ['Nouveau smartphone', 'Il est très beau.'],
    ]));
    fakeLukewarmGemini();

    collectOnce();

    $verdict = fn (string $key) => Article::where('url', 'https://example.com/'.$key)->first()->analysis;
    expect($verdict('php')->verdict)->toBe(RelevanceVerdict::Relevant)
        ->and($verdict('php')->explanation)->toContain('CVE-2026-12345')->toContain('« php »')
        ->and($verdict('php')->score)->toBe(60)
        ->and($verdict('zero')->verdict)->toBe(RelevanceVerdict::Relevant)
        ->and($verdict('zero')->explanation)->toContain('Retenu d’office')
        ->and($verdict('other')->verdict)->toBe(RelevanceVerdict::Irrelevant)
        ->and($verdict('news')->verdict)->toBe(RelevanceVerdict::Irrelevant);
});

test('every article of a priority alert source is kept, even a follow-up of a known story', function () {
    RssSource::create(['name' => 'CERT-FR — Alertes', 'url' => 'https://example.com/feed', 'url_hash' => hash('sha256', 'x'), 'active' => true, 'reliability' => 100, 'always_relevant' => true]);
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->andReturn(securityFeed(['ale' => ['Vulnérabilité dans un équipement', 'Mise à jour.']]));
    fakeLukewarmGemini(alreadyCovered: true);

    collectOnce();

    expect(Article::first()->analysis->verdict)->toBe(RelevanceVerdict::Relevant)
        ->and(Article::first()->analysis->explanation)->toContain('source d’alerte prioritaire');
});

test('a mere repeat of an alert already kept is still dropped', function () {
    RssSource::create(['name' => 'Média', 'url' => 'https://example.com/feed', 'url_hash' => hash('sha256', 'x'), 'active' => true, 'reliability' => 70]);
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->andReturn(securityFeed(['dup' => ['Critical Laravel flaw', 'CVE-2026-9999 in Laravel.']]));
    fakeLukewarmGemini(alreadyCovered: true);

    collectOnce();

    expect(Article::first()->analysis->verdict)->toBe(RelevanceVerdict::Irrelevant);
});

test('the prompt guides gemini step by step on the new focus', function () {
    $settings = app(WatchSettings::class);
    $settings->save([...$settings->all(), 'watched_technologies' => 'php, laravel, filament']);
    RssSource::create(['name' => 'Flux', 'url' => 'https://example.com/feed', 'url_hash' => hash('sha256', 'x'), 'active' => true, 'reliability' => 70]);
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->andReturn(securityFeed(['a' => ['Laravel 14 released', 'New features.']]));
    fakeLukewarmGemini();

    collectOnce();

    Http::assertSent(fn (Request $request) => ! str_contains($request['systemInstruction']['parts'][0]['text'], 'un sur cinq')
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'PHP et Laravel')
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'fait nouveau')
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'Cercle 1 (cœur) : les technologies surveillées (php, laravel, filament)')
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'n\'écarte pas un article pour la seule raison que l\'extrait est bref')
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'Si relevant = true, score >= 60'));
});

test('the local analyzer applies the same alert rule', function () {
    $source = RssSource::create(['name' => 'Flux', 'url' => 'https://example.com/feed', 'url_hash' => hash('sha256', 'x'), 'active' => true, 'reliability' => 10]);
    $article = Article::create(['rss_source_id' => $source->id, 'title' => 'Faille critique dans Composer', 'description' => '', 'url' => 'https://example.com/c', 'canonical_url_hash' => hash('sha256', 'c'), 'collected_at' => now()]);

    app(LocalAnalyzer::class)->analyze($article, app(WatchSettings::class)->all());

    expect($article->fresh()->analysis->verdict)->toBe(RelevanceVerdict::Relevant);
});

test('the sources of the watch are added once and moved feeds are updated', function () {
    $old = RssSource::create(['name' => 'CERT', 'url' => 'https://www.cert.ssi.gouv.fr/alerte/feed/', 'url_hash' => hash('sha256', 'https://www.cert.ssi.gouv.fr/alerte/feed/'), 'active' => true, 'reliability' => 90, 'last_error' => 'Flux indisponible (HTTP 301).']);

    $this->seed(SourceSeeder::class);

    expect($old->fresh()->url)->toBe('https://cert.cyber.gouv.fr/alerte/feed/')->and($old->fresh()->last_error)->toBeNull()
        ->and(RssSource::count())->toBe(count(SourceSeeder::sources()))
        ->and(RssSource::where('name', 'Laravel News')->exists())->toBeTrue();

    // A source the user archived is not brought back by the next cron pass.
    RssSource::where('name', 'Laravel News')->first()->delete();
    $this->seed(SourceSeeder::class);
    expect(RssSource::where('name', 'Laravel News')->exists())->toBeFalse();
});

test('the settings saved before are moved to the new focus by the migration', function () {
    Setting::updateOrCreate(['key' => 'watch'], ['value' => [...app(WatchSettings::class)->all(), 'threshold' => 75, 'irrelevant_retention_days' => 30, 'ai_profile' => 'Ancien profil', 'excluded_keywords' => 'perso']]);

    (require database_path('migrations/2026_12_02_000008_refocus_watch_settings.php'))->up();

    $settings = app(WatchSettings::class)->all();
    expect($settings['threshold'])->toBe(60)->and($settings['irrelevant_retention_days'])->toBe(90)
        ->and($settings['collect_every_hours'])->toBe(1)->and($settings['ai_profile'])->toContain('Laravel')
        ->and($settings['excluded_keywords'])->toBe('perso');
});

test('administrators see a warning when a source fails or the cron stopped', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    RssSource::create(['name' => 'Flux cassé', 'url' => 'https://example.com/feed', 'url_hash' => hash('sha256', 'x'), 'active' => true, 'reliability' => 70, 'last_error' => 'Flux indisponible (HTTP 404).']);
    Setting::updateOrCreate(['key' => HourlyWatch::HEARTBEAT_KEY], ['value' => ['at' => now()->subHours(5)->toIso8601String()]]);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertSee('La veille ne fonctionne pas entièrement')
        ->assertSee('Flux cassé (Flux indisponible (HTTP 404).)')
        ->assertSee('ne s’est pas exécutée depuis', false);

    RssSource::query()->update(['last_error' => null]);
    Setting::updateOrCreate(['key' => HourlyWatch::HEARTBEAT_KEY], ['value' => ['at' => now()->toIso8601String()]]);
    $this->get(route('dashboard'))->assertDontSee('La veille ne fonctionne pas entièrement');

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee('La veille ne fonctionne pas entièrement');
});
