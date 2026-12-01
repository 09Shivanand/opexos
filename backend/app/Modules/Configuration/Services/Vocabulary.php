<?php

namespace App\Modules\Configuration\Services;

use App\Modules\Configuration\Models\Terminology;

/** Resolves configurable nouns for server-generated text (reports, e-mails, AI context). */
final class Vocabulary
{
    /** @var array<string, array{0: string, 1: string}>|null */
    private ?array $map = null;

    public function singular(string $key): string
    {
        return $this->all()[$key][0] ?? Terminology::DEFAULTS[$key][0] ?? $key;
    }

    public function plural(string $key): string
    {
        return $this->all()[$key][1] ?? Terminology::DEFAULTS[$key][1] ?? $key;
    }

    /** @return array<string, array{0: string, 1: string}> */
    public function all(): array
    {
        if ($this->map === null) {
            $this->map = Terminology::DEFAULTS;
            foreach (Terminology::query()->where('locale', 'en')->get() as $t) {
                $this->map[$t->key] = [$t->singular, $t->plural];
            }
        }

        return $this->map;
    }
}
