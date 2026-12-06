<?php

use App\Enums\CollectionStatus;
use App\Livewire\WatchConfiguration;
use App\Models\Article;
use App\Models\CollectionRun;
use App\Models\RssSource;
use App\Models\User;
use App\Services\Feeds\FeedFetcher;
use App\Services\WatchSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['watch.analyzer' => 'gemini', 'services.gemini.key' => 'test-key', 'services.gemini.per_minute' => 100, 'watch.preview_images' => false]);
    RssSource::create(['name' => 'Flux', 'url' => 'https://example.com/feed', 'url_hash' => hash('sha256', 'f'), 'active' => true, 'reliability' => 70]);
});

function hourlyFeed(int $count): string
{
    $items = '';
    for ($i = 1; $i <= $count; $i++) {
        $items .= '<item><title>Article '.$i.'</title><link>https://example.com/a'.$i.'</link><guid>a'.$i.'</guid><description>Texte '.$i.'</description></item>';
    }

    return '<?xml version="1.0"?><rss version="2.0"><channel><title>T</title><link>https://example.com</link><description>d</description>'.$items.'</channel></rss>';
}

test('one hourly pass collects and analyzes everything, beyond a single batch', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-12 10:15', 'Europe/Paris'));
    $settings = app(WatchSettings::class);
    $settings->save([...$settings->all(), 'batch_size' => 5, 'collect_every_hours' => 24]);
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->once()->andReturn(hourlyFeed(12));
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
        'summary' => 'Résumé.', 'reason' => 'Raison.', 'relevant' => true, 'score' => 80, 'categories' => [],
        'criteria' => ['novelty' => 50, 'importance' => 50, 'impact' => 50, 'usefulness' => 50],
    ])]]], 'finishReason' => 'STOP']]])]);

    $this->artisan('veille:cron --minutes=2')->assertSuccessful();

    expect(CollectionRun::first()->status)->toBe(CollectionStatus::Completed)
        ->and(Article::where('analysis_status', 'completed')->count())->toBe(12);

    // An hour later the day's collection has already been done: nothing new is requested.
    $this->travel(1)->hours();
    $this->artisan('veille:cron --minutes=1')->assertSuccessful();
    expect(CollectionRun::count())->toBe(1);
});

test('planned collections can be turned off', function () {
    $settings = app(WatchSettings::class);
    $settings->save([...$settings->all(), 'enabled' => false]);

    $this->artisan('veille:cron --minutes=1')->assertSuccessful();

    expect(CollectionRun::count())->toBe(0);
});

test('livewire and flux scripts are served as static files once published', function () {
    $this->artisan('veille:assets')->assertSuccessful();
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('/vendor/flux/flux-lite.min.js', false)
        ->assertSee('/vendor/livewire/livewire', false)
        ->assertDontSee('/flux/flux.js', false)
        ->assertDontSee('/flux/flux.min.js', false);
});

test('the automatic collection can start once a day at the chosen hour', function () {
    $settings = app(WatchSettings::class);
    $settings->save([...$settings->all(), 'collect_hour' => 6, 'collect_every_hours' => 24]);
    Http::fake();
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->andReturn(hourlyFeed(0));

    $this->travelTo(CarbonImmutable::parse('2026-10-12 06:20', 'Europe/Paris'));
    expect($settings->collectionDue())->toBeTrue();
    $this->artisan('veille:cron --minutes=1')->assertSuccessful();
    expect(CollectionRun::count())->toBe(1)->and($settings->collectionDue())->toBeFalse()
        ->and($settings->nextPlannedAt()->format('Y-m-d H:i'))->toBe('2026-10-13 06:00');

    $this->travelTo(CarbonImmutable::parse('2026-10-13 05:20', 'Europe/Paris'));
    $this->artisan('veille:cron --minutes=1')->assertSuccessful();
    expect(CollectionRun::count())->toBe(1); // Not 6 o'clock yet.

    $this->travelTo(CarbonImmutable::parse('2026-10-13 06:20', 'Europe/Paris'));
    $this->artisan('veille:cron --minutes=1')->assertSuccessful();
    expect(CollectionRun::count())->toBe(2);
});

test('by default the feeds are collected every hour, so busy feeds lose nothing', function () {
    $settings = app(WatchSettings::class);
    Http::fake();
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->andReturn(hourlyFeed(0));

    $this->travelTo(CarbonImmutable::parse('2026-10-12 06:20', 'Europe/Paris'));
    $this->artisan('veille:cron --minutes=1')->assertSuccessful();
    expect(CollectionRun::count())->toBe(1)->and($settings->nextPlannedAt()->format('Y-m-d H:i'))->toBe('2026-10-12 07:00');

    $this->travelTo(CarbonImmutable::parse('2026-10-12 06:50', 'Europe/Paris'));
    $this->artisan('veille:cron --minutes=1')->assertSuccessful();
    expect(CollectionRun::count())->toBe(1); // Same hour: already done.

    $this->travelTo(CarbonImmutable::parse('2026-10-12 07:05', 'Europe/Paris'));
    $this->artisan('veille:cron --minutes=1')->assertSuccessful();
    expect(CollectionRun::count())->toBe(2);
});

test('collections every few hours start from the chosen hour', function () {
    $settings = app(WatchSettings::class);
    $settings->save([...$settings->all(), 'collect_hour' => 6, 'collect_every_hours' => 4]);

    expect($settings->lastPlannedAt(CarbonImmutable::parse('2026-10-12 09:30', 'Europe/Paris'))->format('Y-m-d H:i'))->toBe('2026-10-12 06:00')
        ->and($settings->lastPlannedAt(CarbonImmutable::parse('2026-10-12 10:00', 'Europe/Paris'))->format('Y-m-d H:i'))->toBe('2026-10-12 10:00')
        ->and($settings->lastPlannedAt(CarbonImmutable::parse('2026-10-12 03:10', 'Europe/Paris'))->format('Y-m-d H:i'))->toBe('2026-10-12 02:00')
        ->and($settings->lastPlannedAt(CarbonImmutable::parse('2026-10-12 01:10', 'Europe/Paris'))->format('Y-m-d H:i'))->toBe('2026-10-11 22:00');
});

test('the collection hour is chosen in the watch settings', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $this->actingAs($admin);

    Livewire\Livewire::test(WatchConfiguration::class)
        ->set('settings.collect_hour', '22')->set('settings.collect_every_hours', '24')->call('save')->assertHasNoErrors()->assertSee('22:00');

    expect((int) app(WatchSettings::class)->all()['collect_hour'])->toBe(22)
        ->and(app(WatchSettings::class)->everyHours())->toBe(24);

    Livewire\Livewire::test(WatchConfiguration::class)->set('settings.collect_every_hours', '5')->call('save')->assertHasErrors('settings.collect_every_hours');
    $this->get(route('watch.settings'))->assertSee('Heure de la collecte automatique');
});

test('the history shows when the host cron last ran', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $this->actingAs($admin);
    $this->mock(FeedFetcher::class)->shouldReceive('fetch')->andReturn(hourlyFeed(0));

    $this->get(route('history'))->assertSee('n’a encore jamais été exécutée', false);

    $this->travelTo(CarbonImmutable::parse('2026-10-13 06:05', 'Europe/Paris'));
    $this->artisan('veille:cron', ['--minutes' => 1])->assertSuccessful();

    $this->get(route('history'))->assertSee('Dernier passage de la tâche planifiée (cron) : 13/10/2026 à 06:05');
    $this->travel(3)->hours();
    $this->get(route('history'))->assertSee('plus de 2 heures');
});
