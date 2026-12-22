<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\OpenApi;

/**
 * Compares decoded JSON with the schemas the SchemaBuilder writes. It is stricter than OpenAPI in one way: an object
 * that lists its properties may have no others.
 */
final readonly class SchemaValidator
{
    /**
     * @param array<string, array<string, mixed>> $components the schemas a `$ref` can point at, by name
     */
    public function __construct(
        private array $components = [],
    ) {
    }

    /**
     * What is wrong with a value, each with the path to it; nothing when it matches.
     *
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    public function errors(mixed $value, array $schema, string $path = 'data'): array
    {
        if (isset($schema['$ref'])) {
            $name = basename($schema['$ref']);

            return isset($this->components[$name])
                ? $this->errors($value, $this->components[$name], $path)
                : ["{$path}: the schema [{$name}] does not exist"];
        }

        foreach (['anyOf', 'oneOf'] as $keyword) {
            if (isset($schema[$keyword])) {
                return $this->closestErrors($value, $schema[$keyword], $path);
            }
        }

        if (isset($schema['type']) && ! $this->hasType($value, (array) $schema['type'])) {
            return [sprintf('%s: expected %s, got %s', $path, implode(' or ', (array) $schema['type']), $this->describe($value))];
        }

        if (isset($schema['const']) && $value !== $schema['const']) {
            return [sprintf('%s: expected %s, got %s', $path, json_encode($schema['const']), $this->describe($value))];
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return [sprintf('%s: %s is not one of its values', $path, $this->describe($value))];
        }

        if (! is_array($value)) {
            return [];
        }

        return isset($schema['items'])
            ? $this->itemErrors($value, $schema['items'], $path)
            : $this->propertyErrors($value, $schema, $path);
    }

    /**
     * @param list<array<string, mixed>> $schemas
     *
     * @return list<string>
     */
    private function closestErrors(mixed $value, array $schemas, string $path): array
    {
        $closest = null;

        foreach ($schemas as $schema) {
            $errors = $this->errors($value, $schema, $path);

            if ($errors === []) {
                return [];
            }

            // A branch for another type of value, or of resource, says nothing about what is wrong with this one
            $isAnother = array_any($errors, static fn (string $error): bool => str_starts_with($error, "{$path}: ") || str_starts_with($error, "{$path}.type: "));

            if ($closest === null || ($closest['isAnother'] && ! $isAnother) || ($closest['isAnother'] === $isAnother && count($errors) < count($closest['errors']))) {
                $closest = ['errors' => $errors, 'isAnother' => $isAnother];
            }
        }

        return $closest['errors'] ?? [];
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<string, mixed>    $schema
     *
     * @return list<string>
     */
    private function itemErrors(array $value, array $schema, string $path): array
    {
        $errors = [];

        foreach ($value as $index => $item) {
            $errors = [...$errors, ...$this->errors($item, $schema, "{$path}.{$index}")];
        }

        return $errors;
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<string, mixed>    $schema
     *
     * @return list<string>
     */
    private function propertyErrors(array $value, array $schema, string $path): array
    {
        $errors = [];
        $properties = $schema['properties'] ?? [];
        $others = $schema['additionalProperties'] ?? $properties === [];

        foreach ($schema['required'] ?? [] as $name) {
            if (! array_key_exists($name, $value)) {
                $errors[] = "{$path}.{$name}: missing";
            }
        }

        foreach ($value as $name => $item) {
            if (isset($properties[$name])) {
                $errors = [...$errors, ...$this->errors($item, $properties[$name], "{$path}.{$name}")];
            } elseif (is_array($others)) {
                $errors = [...$errors, ...$this->errors($item, $others, "{$path}.{$name}")];
            } elseif ($others === false) {
                $errors[] = "{$path}.{$name}: not in the schema";
            }
        }

        return $errors;
    }

    /**
     * An empty JSON object decodes to the same empty array as an empty list, so it passes for either.
     *
     * @param list<string> $types
     */
    private function hasType(mixed $value, array $types): bool
    {
        return array_any($types, static fn (string $type): bool => match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
            default => true,
        });
    }

    private function describe(mixed $value): string
    {
        return is_array($value)
            ? (array_is_list($value) ? 'array' : 'object')
            : gettype($value).' '.json_encode($value);
    }
}
