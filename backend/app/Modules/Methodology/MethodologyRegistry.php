<?php

namespace App\Modules\Methodology;

use App\Support\Exceptions\DomainRuleViolation;

/**
 * The methodology registry the Study Engine consults. Live methodologies can be chosen for
 * a study; planned ones are listed so the roadmap is visible, but cannot be selected.
 */
final class MethodologyRegistry
{
    /** @var array<string, Methodology>|null */
    private static ?array $all = null;

    /** @return array<string, Methodology> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (config('methodologies.live') as $key => $def) {
                self::$all[$key] = new Methodology($key, $def + ['status' => 'live']);
            }
            foreach (config('methodologies.planned') as $key => $def) {
                self::$all[$key] = new Methodology($key, $def);
            }
        }

        return self::$all;
    }

    /** @return list<string> keys selectable for a study */
    public static function liveKeys(): array
    {
        return array_keys(array_filter(self::all(), fn (Methodology $m) => $m->isLive()));
    }

    public static function get(string $key): Methodology
    {
        return self::all()[$key] ?? throw new DomainRuleViolation("Unknown methodology “{$key}”.", 'unknown_methodology');
    }

    public static function find(string $keyOrCode): ?Methodology
    {
        foreach (self::all() as $m) {
            if ($m->key === $keyOrCode || $m->code() === strtoupper($keyOrCode)) {
                return $m;
            }
        }

        return null;
    }

    public static function flush(): void
    {
        self::$all = null;
    }
}
