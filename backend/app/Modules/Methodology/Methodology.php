<?php

namespace App\Modules\Methodology;

/** One registered methodology (immutable). See config/methodologies.php. */
final class Methodology
{
    /** @param array<string, mixed> $def */
    public function __construct(public readonly string $key, private readonly array $def) {}

    public function code(): string
    {
        return $this->def['code'];
    }

    public function name(): string
    {
        return $this->def['name'];
    }

    public function isLive(): bool
    {
        return ($this->def['status'] ?? 'live') === 'live';
    }

    /** @return list<string> */
    public function analyses(): array
    {
        return $this->def['analyses'] ?? [];
    }

    public function supports(string $analysis): bool
    {
        return in_array($analysis, $this->analyses(), true);
    }

    /** @return list<string> */
    public function kpis(): array
    {
        return $this->def['kpis'] ?? [];
    }

    /** @return list<string> */
    public function detectors(): array
    {
        return $this->def['detectors'] ?? [];
    }

    /** @return list<string> */
    public function settings(): array
    {
        return $this->def['settings'] ?? [];
    }

    /** @return list<string> */
    public function captureModes(): array
    {
        return $this->def['capture']['modes'] ?? [];
    }

    public function reportTemplate(): ?string
    {
        return $this->def['report_template'] ?? null;
    }

    public function aiInstructions(): ?string
    {
        return $this->def['ai_instructions'] ?? null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['key' => $this->key, 'status' => $this->def['status'] ?? 'live'] + $this->def;
    }
}
