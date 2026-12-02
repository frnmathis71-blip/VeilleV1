<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New watch focus (PHP, Laravel, programming languages, cybersecurity) and less strict selection,
 * applied to the settings already saved from the interface. Values the user made stricter are relaxed;
 * the AI profile and priority keywords are replaced by the new focus.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'watch')->first();
        if ($row === null) {
            return; // Nothing saved yet: the new defaults of config/watch.php apply.
        }
        $values = json_decode((string) $row->value, true);
        if (! is_array($values)) {
            return;
        }
        $defaults = config('watch.defaults');
        $values['threshold'] = min((int) ($values['threshold'] ?? 60), 60);
        $values['irrelevant_retention_days'] = max((int) ($values['irrelevant_retention_days'] ?? 90), 90);
        $values['collect_every_hours'] = $defaults['collect_every_hours'];
        $values['watched_technologies'] = $defaults['watched_technologies'];
        $values['ai_profile'] = $defaults['ai_profile'];
        $values['priority_keywords'] = $defaults['priority_keywords'];
        DB::table('settings')->where('key', 'watch')->update(['value' => json_encode($values, JSON_UNESCAPED_UNICODE)]);
    }

    public function down(): void
    {
        // Settings remain editable from the interface.
    }
};
