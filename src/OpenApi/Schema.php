<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\OpenApi;

/**
 * Builds the nested definitions a resource's schema() needs. Wherever a type goes, it takes what schema() takes: a
 * shorthand, a resource or enum class, or another definition.
 */
final class Schema
{
    /**
     * An object with all of these properties.
     *
     * @param array<string, array<string, mixed>|string> $properties
     *
     * @return array<string, mixed>
     */
    public static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'required' => array_keys($properties),
            'properties' => $properties,
        ];
    }

    /**
     * @param array<string, mixed>|string $type
     *
     * @return array<string, mixed>
     */
    public static function listOf(array | string $type): array
    {
        return ['type' => 'array', 'items' => $type];
    }

    /**
     * An object with any keys, and values of one type.
     *
     * @param array<string, mixed>|string $type
     *
     * @return array<string, mixed>
     */
    public static function mapOf(array | string $type): array
    {
        return ['type' => 'object', 'additionalProperties' => $type];
    }

    /**
     * @param array<string, mixed>|string $type
     *
     * @return array<string, mixed>
     */
    public static function nullable(array | string $type): array
    {
        return ['anyOf' => [$type, ['type' => 'null']]];
    }
}
