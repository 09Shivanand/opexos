<?php

namespace App\Support\Json;

/**
 * A small JSON Schema validator for the keywords OpExOS schemas use: type, required,
 * properties, additionalProperties, items, enum, pattern, minLength, maxLength, minimum,
 * maximum, minItems and local $ref ("#/definitions/..."). Errors carry a JSON pointer path.
 */
final class SchemaValidator
{
    /** @var list<string> */
    private array $errors = [];

    /** @param array<string, mixed> $schema */
    public function __construct(private readonly array $schema) {}

    public static function fromFile(string $path): self
    {
        return new self(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    public function validate(mixed $data): array
    {
        $this->errors = [];
        $this->check($data, $this->schema, '');

        return $this->errors;
    }

    /** @param array<string, mixed> $schema */
    private function check(mixed $value, array $schema, string $path): void
    {
        if (isset($schema['$ref'])) {
            $schema = $this->resolve($schema['$ref']);
        }
        $at = $path === '' ? '/' : $path;

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $this->errors[] = "{$at}: must be one of ".implode(', ', array_map('json_encode', $schema['enum'])).'.';

            return;
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $ok = false;
            foreach ($types as $t) {
                if ($this->isType($value, $t)) {
                    $ok = true;
                    break;
                }
            }
            if (! $ok) {
                $this->errors[] = "{$at}: expected ".implode(' or ', $types).'.';

                return;
            }
        }

        if (is_string($value)) {
            if (isset($schema['minLength']) && mb_strlen($value) < $schema['minLength']) {
                $this->errors[] = "{$at}: shorter than {$schema['minLength']} characters.";
            }
            if (isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
                $this->errors[] = "{$at}: longer than {$schema['maxLength']} characters.";
            }
            if (isset($schema['pattern']) && ! preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value)) {
                $this->errors[] = "{$at}: does not match the expected format.";
            }
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $this->errors[] = "{$at}: below the minimum {$schema['minimum']}.";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $this->errors[] = "{$at}: above the maximum {$schema['maximum']}.";
            }
        }

        if (is_array($value) && array_is_list($value) && ($schema['type'] ?? null) === 'array') {
            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                $this->errors[] = "{$at}: needs at least {$schema['minItems']} item(s).";
            }
            if (isset($schema['items'])) {
                foreach ($value as $i => $item) {
                    $this->check($item, $schema['items'], "{$path}/{$i}");
                }
            }

            return;
        }

        if (is_array($value) && ($schema['type'] ?? 'object') === 'object') {
            foreach ($schema['required'] ?? [] as $req) {
                if (! array_key_exists($req, $value)) {
                    $this->errors[] = "{$at}: missing required property “{$req}”.";
                }
            }
            $props = $schema['properties'] ?? [];
            foreach ($value as $k => $v) {
                if (isset($props[$k])) {
                    $this->check($v, $props[$k], "{$path}/{$k}");
                } elseif (array_key_exists('additionalProperties', $schema)) {
                    if ($schema['additionalProperties'] === false) {
                        $this->errors[] = "{$at}: unknown property “{$k}”.";
                    } elseif (is_array($schema['additionalProperties'])) {
                        $this->check($v, $schema['additionalProperties'], "{$path}/{$k}");
                    }
                }
            }
        }
    }

    private function isType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
            'array' => is_array($value) && array_is_list($value),
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            default => false,
        };
    }

    /** @return array<string, mixed> */
    private function resolve(string $ref): array
    {
        $node = $this->schema;
        foreach (explode('/', substr($ref, 2)) as $part) {
            $node = $node[$part] ?? throw new \InvalidArgumentException("Unresolvable \$ref {$ref}");
        }

        return $node;
    }
}
