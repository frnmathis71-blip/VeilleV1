<?php

namespace App\Services;

use App\Models\CollectionRun;
use App\Models\Setting;
use Carbon\CarbonImmutable;

class WatchSettings
{
    /** Collection times are expressed in the user's time zone. */
    public const TIMEZONE = 'Europe/Paris';

    /** @return array<string, mixed> */
    public function all(): array
    {
        $stored = Setting::where('key', 'watch')->value('value');
        $values = is_string($stored) ? json_decode($stored, true) : $stored;

        return array_replace(config('watch.defaults'), is_array($values) ? $values : []);
    }

    public function threshold(): int
    {
        return (int) $this->all()['threshold'];
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        Setting::updateOrCreate(['key' => 'watch'], ['value' => $values]);
    }

    /** Hours between two automatic collections: a divisor of 24, so the slots fall at the same times every day. */
    public const FREQUENCIES = [1, 2, 3, 4, 6, 8, 12, 24];

    public function everyHours(): int
    {
        $hours = (int) ($this->all()['collect_every_hours'] ?? 24);

        return in_array($hours, self::FREQUENCIES, true) ? $hours : 24;
    }

    /**
     * Most recent planned collection time. Slots start at the chosen hour and repeat every
     * "collect_every_hours" hours (hourly by default, so feeds never drop articles between two passes).
     */
    public function lastPlannedAt(?CarbonImmutable $now = null): CarbonImmutable
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE);
        $anchor = max(0, min(23, (int) $this->all()['collect_hour']));
        $every = $this->everyHours();
        for ($back = 0; $back < 24; $back++) {
            $slot = $now->subHours($back);
            if ((($slot->hour - $anchor) % $every + $every) % $every === 0) {
                return $slot->setTime($slot->hour, 0);
            }
        }

        return $now->setTime($anchor, 0); // Unreachable: every frequency divides 24.
    }

    /** True when the planned collection of the current day has not been started yet. */
    public function collectionDue(): bool
    {
        if (! $this->all()['enabled']) {
            return false;
        }

        return ! CollectionRun::where('trigger', 'scheduled')
            ->where('created_at', '>=', $this->lastPlannedAt()->utc())
            ->exists();
    }

    /** Human readable description of the next automatic collection, for the interface. */
    public function nextPlannedLabel(): string
    {
        if (! $this->all()['enabled']) {
            return 'collectes automatiques désactivées';
        }
        if ($this->collectionDue()) {
            return 'au prochain passage du cron (celle de '.$this->lastPlannedAt()->format('H:i').' n’a pas encore été lancée)';
        }
        if ($this->everyHours() < 24) {
            return $this->nextPlannedAt()->translatedFormat('l j F \à H:i').', puis toutes les '.($this->everyHours() === 1 ? 'heures' : $this->everyHours().' heures');
        }

        return $this->nextPlannedAt()->translatedFormat('l j F \à H:i');
    }

    /** Next planned collection time, in the user's time zone. */
    public function nextPlannedAt(): CarbonImmutable
    {
        return $this->collectionDue() ? $this->lastPlannedAt() : $this->lastPlannedAt()->addHours($this->everyHours());
    }
}
