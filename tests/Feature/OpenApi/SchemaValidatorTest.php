<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Feature\OpenApi;

use BlueBeetle\ApiToolkit\OpenApi\SchemaValidator;
use stdClass;

it('accepts what matches', function (mixed $value, array $schema) {
    expect(new SchemaValidator()->errors(json_decode(json_encode($value)), $schema))->toBe([]);
})->with([
    'string' => ['a', ['type' => 'string']],
    'integer' => [1, ['type' => 'integer']],
    'whole number' => [1, ['type' => 'number']],
    'number' => [1.5, ['type' => 'number']],
    'boolean' => [false, ['type' => 'boolean']],
    'null' => [null, ['type' => ['string', 'null']]],
    'enum' => ['a', ['type' => 'string', 'enum' => ['a', 'b']]],
    'list' => [['a', 'b'], ['type' => 'array', 'items' => ['type' => 'string']]],
    'empty list' => [[], ['type' => 'array']],
    'empty object' => [new stdClass(), ['type' => 'object']],
    'open object' => [['a' => 1], ['type' => 'object']],
    'optional property' => [new stdClass(), ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]],
    'map' => [['en' => 'a'], ['type' => 'object', 'additionalProperties' => ['type' => 'string']]],
    'any of' => [null, ['anyOf' => [['type' => 'string'], ['type' => 'null']]]],
    'unknown type' => ['a', ['type' => 'other']],
]);

it('says what does not match, and where', function (mixed $value, array $schema, array $errors) {
    expect(new SchemaValidator()->errors(json_decode(json_encode($value)), $schema))->toBe($errors);
})->with([
    'type' => ['1', ['type' => 'integer'], ['data: expected integer, got string "1"']],
    'types' => [1, ['type' => ['string', 'null']], ['data: expected string or null, got integer 1']],
    'float' => [1.5, ['type' => 'integer'], ['data: expected integer, got double 1.5']],
    'const' => ['b', ['type' => 'string', 'const' => 'a'], ['data: expected "a", got string "b"']],
    'enum' => ['c', ['type' => 'string', 'enum' => ['a', 'b']], ['data: string "c" is not one of its values']],
    'object for a list' => [['a' => 1], ['type' => 'array'], ['data: expected array, got object']],
    'empty list for an object' => [[], ['type' => 'object'], ['data: expected object, got array']],
    'list for an object' => [['a'], ['type' => 'object'], ['data: expected object, got array']],
    'item' => [['a', 1], ['type' => 'array', 'items' => ['type' => 'string']], ['data.1: expected string, got integer 1']],
    'map value' => [['en' => 1], ['type' => 'object', 'additionalProperties' => ['type' => 'string']], ['data.en: expected string, got integer 1']],
    'missing and extra' => [
        ['b' => 1],
        ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'string']]],
        ['data.a: missing', 'data.b: not in the schema'],
    ],
    'unknown reference' => ['a', ['$ref' => '#/components/schemas/Other'], ['data: the schema [Other] does not exist']],
]);

it('reports the closest of several schemas', function () {
    $record = static fn (string $type, string $field): array => [
        'type' => 'object',
        'required' => ['type', $field],
        'properties' => ['type' => ['type' => 'string', 'const' => $type], $field => ['type' => 'string']],
    ];

    $validator = new SchemaValidator(['Tag' => $record('tags', 'name'), 'Unit' => $record('units', 'symbol')]);
    $schema = ['anyOf' => [['$ref' => '#/components/schemas/Tag'], ['$ref' => '#/components/schemas/Unit'], ['type' => 'null']]];

    expect($validator->errors((object) ['type' => 'units', 'symbol' => 1], $schema))->toBe(['data.symbol: expected string, got integer 1']);
    expect($validator->errors((object) ['type' => 'units', 'symbol' => 'kg'], $schema))->toBe([]);
});
