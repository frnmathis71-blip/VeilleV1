<?php

return [
    // "gemini" asks Google Gemini to judge each article; "local" keeps the keyword heuristic.
    'analyzer' => env('WATCH_ANALYZER', 'gemini'),
    // When a feed gives no image, read the og:image declared in the <head> of the article page.
    'preview_images' => (bool) env('WATCH_PREVIEW_IMAGES', true),
    'defaults' => [
        'threshold' => 60,
        'batch_size' => 30,
        // Hour (0-23, Paris time) of the first automatic collection of the day.
        'collect_hour' => 6,
        // Hours between two automatic collections (1, 2, 3, 4, 6, 8, 12 or 24). A feed only lists its last
        // 10 to 50 entries: collecting once a day loses everything a busy site publishes in between.
        'collect_every_hours' => 1,
        // After this many minutes a collection closes; unanalyzed articles wait for the next one.
        'max_run_minutes' => 40,
        // Articles published earlier than this are judged outdated without calling the AI.
        'max_age_days' => 7,
        'retention_days' => 180,
        'enabled' => true,
        'priority_keywords' => 'php, laravel, composer, symfony, livewire, langage de programmation, nouvelle version, '
            .'faille, vulnérabilité, cve, zero-day, ransomware, fuite de données, correctif de sécurité, open source, framework',
        'excluded_keywords' => 'code promo, bon plan, soldes',
        'irrelevant_retention_days' => 90,
        // A vulnerability that touches one of these technologies is kept whatever its score (see Scoring::criticalAlert).
        'watched_technologies' => 'php, laravel, composer, symfony, livewire, wordpress, mysql, mariadb, apache, nginx, openssl',
        'ai_profile' => "Veille sur le développement informatique pour un étudiant en BTS SIO (options SLAM et SISR).\n"
            .'Au centre : PHP et Laravel (nouvelles versions, fonctionnalités, dépréciations, failles, écosystème Composer, Symfony, Livewire), '
            .'les langages de programmation (sorties de versions, évolutions majeures, outils de développement) '
            .'et la cybersécurité dans son ensemble (failles et CVE, correctifs, vulnérabilités activement exploitées, attaques, fuites de données, '
            ."bonnes pratiques de développement sécurisé).\n"
            ."Également pertinent : développement web, bases de données, open source, réseaux et systèmes, cloud et IA lorsqu'ils concernent un développeur.\n"
            .'Impertinent : promotions et bons plans, tests de produits grand public sans contenu technique, rumeurs, '
            ."people, jeux vidéo sans angle technique, articles sans rapport avec l'informatique.",
        'weights' => ['novelty' => 25, 'importance' => 15, 'impact' => 15, 'usefulness' => 20, 'originality' => 5, 'reliability' => 10, 'freshness' => 10],
    ],
    // Words that make a security article an alert kept automatically (Scoring::criticalAlert).
    'alerts' => [
        'vulnerability' => ['vulnérabilité', 'vulnérabilités', 'vulnerability', 'vulnerabilities', 'faille', 'failles', 'flaw', 'exploit',
            'zero-day', '0-day', 'zero day', 'backdoor', 'porte dérobée', 'injection sql', 'sql injection', 'rce', 'cve'],
        'severity' => ['critique', 'critiques', 'critical', 'zero-day', '0-day', 'zero day', 'activement exploitée', 'activement exploitées',
            'exploitée activement', 'exploitées activement', 'actively exploited', 'exploited in the wild', 'under active exploitation',
            'wormable', 'cvss 9', 'cvss 10', 'cvss score of 9', 'cvss score of 10', 'urgence', 'emergency patch', 'correctif d’urgence', "correctif d'urgence"],
    ],
    'keywords' => [
        'php-laravel' => ['php', 'laravel', 'composer', 'symfony', 'livewire', 'eloquent', 'artisan', 'packagist', 'phpstan', 'pest'],
        'vulnerabilites' => ['cve', 'vulnérabilité', 'vulnerability', 'faille', 'zero-day', 'exploit', 'correctif de sécurité', 'security update', 'patch'],
        'intelligence-artificielle' => ['intelligence artificielle', 'machine learning', 'llm', 'openai', 'anthropic', 'neural', 'gpt'],
        'cybersecurite' => ['cybersécurité', 'ransomware', 'vulnerability', 'vulnérabilité', 'cve-', 'malware', 'security flaw'],
        'developpement-web' => ['javascript', 'html', 'css', 'web development', 'frontend', 'backend'],
        'programmation' => ['framework', 'python', 'rust', 'typescript', 'javascript', 'java', 'kotlin', 'golang', 'c#', '.net', 'node.js', 'compilateur', 'compiler', 'langage', 'developer', 'développeur'],
        'materiel' => ['hardware', 'matériel', 'ordinateur', 'laptop', 'ssd'],
        'processeurs-gpu' => ['processeur', 'gpu', 'cpu', 'nvidia', 'ryzen', 'geforce'],
        'systemes-exploitation' => ['linux', 'windows', 'macos', 'android', 'ios'],
        'cloud' => ['cloud', 'kubernetes', 'docker', 'aws', 'azure'],
        'reseaux' => ['réseau', 'network', '5g', '6g', 'wifi', 'wi-fi', 'télécommunication'],
        'mobile' => ['smartphone', 'iphone', 'pixel', 'mobile', 'samsung'],
        'robotique' => ['robot', 'robotics', 'automatisation', 'automation'],
        'innovations' => ['research', 'recherche', 'scientifique', 'breakthrough', 'quantum'],
        'open-source' => ['open source', 'open-source', 'github', 'logiciel libre'],
        'bases-de-donnees' => ['database', 'base de données', 'postgresql', 'mysql', 'sqlite', 'mongodb'],
        'technologies-emergentes' => ['quantique', 'quantum', 'réalité augmentée', 'virtual reality', 'fusion'],
    ],
];
