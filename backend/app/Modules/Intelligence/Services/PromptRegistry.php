<?php

namespace App\Modules\Intelligence\Services;

use RuntimeException;

/**
 * Versioned prompts: resources/prompts/<capability>/<semver>.md (front matter + "# System"
 * and "# Instructions" sections) with the output schema in <semver>.schema.json.
 * The highest version is used unless a version is pinned.
 */
final class PromptRegistry
{
    public static function directory(): string
    {
        return resource_path('prompts');
    }

    /** @return array{capability: string, version: string, system: string, instructions: string, schema: array<string, mixed>} */
    public function get(string $capability, ?string $version = null): array
    {
        $dir = self::directory().'/'.$capability;
        $versions = array_map(fn ($f) => basename($f, '.md'), glob($dir.'/*.md') ?: []);
        usort($versions, 'version_compare');
        $version ??= end($versions) ?: null;
        if (! $version || ! in_array($version, $versions, true)) {
            throw new RuntimeException("No prompt for {$capability}".($version ? " {$version}" : ''));
        }
        $text = (string) file_get_contents("{$dir}/{$version}.md");
        if (! preg_match('/^---\n(.*?)\n---\n(.*)$/s', $text, $m)) {
            throw new RuntimeException("Prompt {$capability} {$version} has no front matter");
        }
        $meta = [];
        foreach (explode("\n", $m[1]) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = array_map('trim', explode(':', $line, 2));
                $meta[$k] = $v;
            }
        }
        if (($meta['capability'] ?? null) !== $capability || ($meta['version'] ?? null) !== $version) {
            throw new RuntimeException("Prompt {$capability} {$version}: front matter does not match its path");
        }
        if (! preg_match('/# System\n(.*?)\n# Instructions\n(.*)$/s', $m[2], $parts)) {
            throw new RuntimeException("Prompt {$capability} {$version} needs # System and # Instructions sections");
        }
        $schema = json_decode((string) file_get_contents("{$dir}/{$version}.schema.json"), true, 512, JSON_THROW_ON_ERROR);

        return ['capability' => $capability, 'version' => $version, 'system' => trim($parts[1]), 'instructions' => trim($parts[2]), 'schema' => $schema];
    }
}
