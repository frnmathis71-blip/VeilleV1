<?php

namespace Database\Seeders;

use App\Models\RssSource;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Sources of the watch: PHP and Laravel, programming languages, cybersecurity.
 * Each version of the list is added once: a source the user archived or disabled is never brought back.
 * Run on every cron pass (cron/veille.php), so it must stay cheap and idempotent.
 */
class SourceSeeder extends Seeder
{
    public const VERSION = 1;

    private const VERSION_KEY = 'sources_seed_version';

    /** Feeds that moved: old address => new address (the old one now answers with a redirect). */
    private const MOVED = [
        'https://www.cert.ssi.gouv.fr/alerte/feed/' => 'https://cert.cyber.gouv.fr/alerte/feed/',
        'https://www.cert.ssi.gouv.fr/avis/feed/' => 'https://cert.cyber.gouv.fr/avis/feed/',
        'https://www.cert.ssi.gouv.fr/actualite/feed/' => 'https://cert.cyber.gouv.fr/actualite/feed/',
        'https://www.cert.ssi.gouv.fr/feed/' => 'https://cert.cyber.gouv.fr/feed/',
    ];

    /** @return list<array{0: string, 1: string, 2: string, 3: int, 4?: bool}> name, url, language, reliability, alert source */
    public static function sources(): array
    {
        return [
            // Cybersecurity: official alerts first.
            ['CERT-FR — Alertes', 'https://cert.cyber.gouv.fr/alerte/feed/', 'fr', 100, true],
            ['CERT-FR — Avis de sécurité', 'https://cert.cyber.gouv.fr/avis/feed/', 'fr', 95],
            ['CERT-FR — Actualités', 'https://cert.cyber.gouv.fr/actualite/feed/', 'fr', 95],
            ['The Hacker News', 'https://feeds.feedburner.com/TheHackersNews', 'en', 80],
            ['BleepingComputer', 'https://www.bleepingcomputer.com/feed/', 'en', 85],
            ['SecurityWeek', 'https://www.securityweek.com/feed/', 'en', 80],
            ['Le Monde Informatique — Cybersécurité', 'https://www.lemondeinformatique.fr/flux/cybersecurite-conformite.xml', 'fr', 75],
            ['IT-Connect', 'https://www.it-connect.fr/feed/', 'fr', 75],
            // PHP and Laravel.
            ['PHP.net — Actualités et versions', 'https://www.php.net/feed.atom', 'en', 100],
            ['Blog Laravel', 'https://laravel.com/feed', 'en', 95],
            ['Laravel News', 'https://feed.laravel-news.com/', 'en', 85],
            ['Securing Laravel', 'https://securinglaravel.com/rss/', 'en', 85],
            ['Blog Symfony', 'https://feeds.feedburner.com/symfony/blog', 'en', 90],
            ['stitcher.io (PHP)', 'https://stitcher.io/rss', 'en', 80],
            ['PHPStan', 'https://phpstan.org/rss.xml', 'en', 85],
            ['JetBrains PhpStorm', 'https://blog.jetbrains.com/phpstorm/feed/', 'en', 75],
            // Programming languages and development.
            ['Python Insider', 'https://blog.python.org/feeds/posts/default', 'en', 95],
            ['Blog Rust', 'https://blog.rust-lang.org/feed.xml', 'en', 95],
            ['Blog Go', 'https://go.dev/blog/feed.atom', 'en', 95],
            ['Blog Node.js', 'https://nodejs.org/en/feed/blog.xml', 'en', 95],
            ['Blog TypeScript', 'https://devblogs.microsoft.com/typescript/feed/', 'en', 90],
            ['Inside Java', 'https://inside.java/feed.xml', 'en', 90],
            ['Blog .NET', 'https://devblogs.microsoft.com/dotnet/feed/', 'en', 85],
            ['Blog GitHub', 'https://blog.github.com/feed/', 'en', 80],
            ['InfoQ', 'https://feed.infoq.com/', 'en', 80],
            ['Developpez.com', 'https://www.developpez.com/index/rss', 'fr', 70],
        ];
    }

    public function run(): void
    {
        foreach (self::MOVED as $old => $new) {
            $source = RssSource::withTrashed()->where('url_hash', hash('sha256', $old))->first();
            if ($source && ! RssSource::withTrashed()->where('url_hash', hash('sha256', $new))->exists()) {
                $source->update(['url' => $new, 'url_hash' => hash('sha256', $new), 'last_error' => null]);
            }
        }
        $done = (int) (Setting::where('key', self::VERSION_KEY)->value('value') ?? 0);
        if ($done >= self::VERSION) {
            return;
        }
        foreach (self::sources() as $source) {
            [$name, $url, $language, $reliability] = $source;
            $hash = hash('sha256', $url);
            if (RssSource::withTrashed()->where('url_hash', $hash)->exists()) {
                continue;
            }
            RssSource::create([
                'name' => $name, 'url' => $url, 'url_hash' => $hash, 'language' => $language,
                'reliability' => $reliability, 'active' => true, 'always_relevant' => $source[4] ?? false,
            ]);
        }
        Setting::updateOrCreate(['key' => self::VERSION_KEY], ['value' => self::VERSION]);
    }
}
