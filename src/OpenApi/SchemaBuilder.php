<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\OpenApi;

use BlueBeetle\ApiToolkit\Parsers\Filters\DateFilter;
use BlueBeetle\ApiToolkit\Parsers\Filters\ExactFilter;
use BlueBeetle\ApiToolkit\Parsers\Filters\PartialFilter;
use BlueBeetle\ApiToolkit\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

final class SchemaBuilder
{
    /**
     * A resource's schema and those of every resource it refers to, in its relationships or its attributes, by name.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, array<string, mixed>>
     */
    public function components(string $resourceClass): array
    {
        $schemas = [];
        $pending = [$resourceClass];

        while ($pending !== []) {
            $class = $this->shown(array_shift($pending));
            $name = $this->schemaName($class);

            if (isset($schemas[$name])) {
                continue;
            }

            $schemas[$name] = $this->buildResourceSchema($class);
            $resource = app($class);

            $pending = [...$pending, ...array_values($resource->relationships()), ...$this->resourcesIn($resource->schema())];
        }

        return $schemas;
    }

    /**
     * Build an OpenAPI schema for a JSON:API resource object.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, mixed>
     */
    public function buildResourceSchema(string $resourceClass): array
    {
        $resource = app($this->shown($resourceClass));
        $attributesSchema = $this->buildAttributesSchema($resource);
        $relationshipsSchema = $this->buildRelationshipsSchema($resource);

        $properties = [
            'type' => $this->typeSchema($resource),
            'id' => [
                'type' => 'string',
                'example' => '1',
            ],
            'attributes' => $attributesSchema,
            'relationships' => $relationshipsSchema,
            'links' => [
                'type' => 'object',
                'additionalProperties' => ['type' => 'string'],
            ],
            'meta' => [
                'type' => 'object',
                'additionalProperties' => true,
            ],
        ];

        return [
            'type' => 'object',
            'required' => ['type', 'id', 'attributes'],
            'properties' => $properties,
        ];
    }

    /**
     * Build the attributes schema by reading the model's column types and casts.
     *
     * @return array<string, mixed>
     */
    public function buildAttributesSchema(Resource $resource): array
    {
        $schema = $resource->schema();

        if ($schema !== []) {
            return $this->normalize(Schema::object($schema));
        }

        $modelClass = $resource->getModel();

        if ($modelClass === '' || ! is_subclass_of($modelClass, Model::class)) {
            return ['type' => 'object', 'additionalProperties' => true];
        }

        $model = new $modelClass();
        $properties = $this->inferPropertiesFromModel($model);

        if ($properties === []) {
            return ['type' => 'object', 'additionalProperties' => true];
        }

        return [
            'type' => 'object',
            'properties' => $properties,
        ];
    }

    /**
     * Build the relationships schema from the resource's relationships.
     *
     * @return array<string, mixed>
     */
    public function buildRelationshipsSchema(Resource $resource): array
    {
        $relationships = $resource->relationships();

        if ($relationships === []) {
            return ['type' => 'object'];
        }

        $properties = [];

        foreach ($relationships as $name => $relatedResourceClass) {
            $identifier = [
                'type' => 'object',
                'required' => ['type', 'id'],
                'properties' => [
                    'type' => $this->typeSchema(app($this->shown($relatedResourceClass))),
                    'id' => ['type' => 'string'],
                ],
            ];
            $identifiers = ['type' => 'array', 'items' => $identifier];

            $properties[$name] = [
                'type' => 'object',
                'required' => ['data'],
                'properties' => [
                    'data' => match ($this->isToMany($resource, $name)) {
                        true => $identifiers,
                        false => ['oneOf' => [$identifier, ['type' => 'null']]],
                        null => ['oneOf' => [$identifier, $identifiers, ['type' => 'null']]],
                    },
                ],
            ];
        }

        return [
            'type' => 'object',
            'properties' => $properties,
        ];
    }

    /**
     * Build query parameters from the resource's allowed filters, sorts, and includes.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return list<array<string, mixed>>
     */
    public function buildQueryParameters(string $resourceClass, bool $hasPageNumber = true, bool $hasPageCursor = true): array
    {
        $resource = app($resourceClass);
        $parameters = [];

        foreach ($resource->allowedFilters() as $field => $filter) {
            $filterType = $this->resolveFilterType($filter);

            $parameters[] = [
                'name' => "filter[{$field}]",
                'in' => 'query',
                'required' => false,
                'schema' => $filterType,
                'description' => "Filter by {$field}",
            ];
        }

        $allowedSorts = $resource->allowedSorts();

        if ($allowedSorts !== []) {
            $sortValues = [];

            foreach ($allowedSorts as $field) {
                $sortValues[] = $field;
                $sortValues[] = '-'.$field;
            }

            $parameters[] = [
                'name' => 'sort',
                'in' => 'query',
                'required' => false,
                'schema' => [
                    'type' => 'string',
                    'example' => $resource->defaultSort() ?? $sortValues[0],
                ],
                'description' => 'Sort by field. Prefix with - for descending. Comma-separated for multiple. Allowed: '.implode(', ', $allowedSorts),
            ];
        }

        $parameters = [...$parameters, ...$this->buildIncludeParameters($resourceClass)];

        if ($hasPageNumber) {
            $parameters[] = [
                'name' => 'page[number]',
                'in' => 'query',
                'required' => false,
                'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                'description' => 'Page number (offset pagination)',
            ];
        }

        $parameters[] = [
            'name' => 'page[size]',
            'in' => 'query',
            'required' => false,
            'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 20],
            'description' => 'Number of items per page',
        ];

        if ($hasPageCursor) {
            $parameters[] = [
                'name' => 'page[cursor]',
                'in' => 'query',
                'required' => false,
                'schema' => ['type' => 'string'],
                'description' => $hasPageNumber
                    ? 'Cursor for cursor-based pagination (alternative to page[number])'
                    : 'Cursor of the page to read, as given in links.next and links.prev',
            ];
        }

        return $parameters;
    }

    /**
     * The `include` parameter naming the relationships a resource allows, if it allows any.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return list<array<string, mixed>>
     */
    public function buildIncludeParameters(string $resourceClass): array
    {
        $allowedIncludes = app($resourceClass)->allowedIncludes();

        if ($allowedIncludes === []) {
            return [];
        }

        return [
            [
                'name' => 'include',
                'in' => 'query',
                'required' => false,
                'schema' => [
                    'type' => 'string',
                    'example' => $allowedIncludes[0],
                ],
                'description' => 'Include related resources. Comma-separated. Allowed: '.implode(', ', $allowedIncludes),
            ],
        ];
    }

    /**
     * Build a JSON:API collection response schema.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, mixed>
     */
    public function buildCollectionSchema(string $resourceClass): array
    {
        $schemaName = $this->schemaName($resourceClass);

        return [
            'type' => 'object',
            'required' => ['data'],
            'properties' => [
                'data' => [
                    'type' => 'array',
                    'items' => ['$ref' => "#/components/schemas/{$schemaName}"],
                ],
                ...$this->includedSchema($resourceClass),
                'meta' => [
                    'type' => 'object',
                    'properties' => [
                        'page' => [
                            'type' => 'object',
                            'properties' => [
                                'currentPage' => ['type' => 'integer'],
                                'lastPage' => ['type' => 'integer'],
                                'perPage' => ['type' => 'integer'],
                                'total' => ['type' => 'integer'],
                            ],
                        ],
                    ],
                ],
                'links' => [
                    'type' => 'object',
                    'properties' => [
                        'first' => ['type' => ['string', 'null']],
                        'last' => ['type' => ['string', 'null']],
                        'prev' => ['type' => ['string', 'null']],
                        'next' => ['type' => ['string', 'null']],
                    ],
                ],
            ],
        ];
    }

    /**
     * Build a JSON:API single resource response schema.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, mixed>
     */
    public function buildSingleSchema(string $resourceClass): array
    {
        $schemaName = $this->schemaName($resourceClass);

        return [
            'type' => 'object',
            'required' => ['data'],
            'properties' => [
                'data' => ['$ref' => "#/components/schemas/{$schemaName}"],
                ...$this->includedSchema($resourceClass),
            ],
        ];
    }

    /**
     * The schema of an answer whose `data` is a list that isn't paginated.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, mixed>
     */
    public function buildListSchema(string $resourceClass): array
    {
        return [
            'type' => 'object',
            'required' => ['data'],
            'properties' => [
                'data' => ['type' => 'array', 'items' => ['$ref' => "#/components/schemas/{$this->schemaName($resourceClass)}"]],
                ...$this->includedSchema($resourceClass),
            ],
        ];
    }

    /**
     * The schema of an answer whose records are what the resource's schema() describes, without a type or an id.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, mixed>
     */
    public function buildUnwrappedSchema(string $resourceClass, bool $list): array
    {
        $record = $this->buildAttributesSchema(app($resourceClass));

        return [
            'type' => 'object',
            'required' => ['data'],
            'properties' => ['data' => $list ? ['type' => 'array', 'items' => $record] : $record],
        ];
    }

    /**
     * The schema of an answer whose `data` can also be null.
     *
     * @param array<string, mixed> $answer
     *
     * @return array<string, mixed>
     */
    public function nullableData(array $answer): array
    {
        $answer['properties']['data'] = Schema::nullable($answer['properties']['data']);

        return $answer;
    }

    /**
     * Build a JSON:API error response schema.
     *
     * @return array<string, mixed>
     */
    public function buildErrorSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['errors'],
            'properties' => [
                'errors' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['status', 'title'],
                        'properties' => [
                            'status' => ['type' => 'string', 'example' => '400'],
                            'code' => ['type' => 'string', 'example' => 'invalid_request_error'],
                            'title' => ['type' => 'string', 'example' => 'Bad Request'],
                            'detail' => ['type' => 'string'],
                            'source' => [
                                'type' => 'object',
                                'properties' => [
                                    'pointer' => ['type' => 'string', 'example' => '/name'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    public function schemaName(string $resourceClass): string
    {
        return str_replace('Resource', '', class_basename($this->shown($resourceClass)));
    }

    /**
     * The resource whose records a resource shows: the one it stands for, or else itself.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return class-string<resource>
     */
    private function shown(string $resourceClass): string
    {
        $standsFor = app($resourceClass)->standsFor();

        return $standsFor === [] ? $resourceClass : $this->shown(array_first($standsFor));
    }

    /**
     * The resources a schema() refers to.
     *
     * @param array<array-key, mixed> $schema
     *
     * @return list<class-string<resource>>
     */
    public function resourcesIn(array $schema): array
    {
        $resources = [];

        array_walk_recursive($schema, static function (mixed $type) use (&$resources): void {
            $class = is_string($type) ? mb_ltrim($type, '?') : '';

            if (is_subclass_of($class, Resource::class)) {
                $resources[] = $class;
            }
        });

        return $resources;
    }

    /**
     * Included records are of any of the resources the relationships name.
     *
     * @param class-string<resource> $resourceClass
     *
     * @return array<string, array<string, mixed>>
     */
    private function includedSchema(string $resourceClass): array
    {
        $names = array_values(array_unique(array_map($this->schemaName(...), array_values(app($resourceClass)->relationships()))));

        if ($names === []) {
            return [];
        }

        $references = array_map(static fn (string $name): array => ['$ref' => "#/components/schemas/{$name}"], $names);

        return [
            'included' => [
                'type' => 'array',
                'items' => count($references) === 1 ? $references[0] : ['anyOf' => $references],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function typeSchema(Resource $resource): array
    {
        $type = $this->typeOf($resource);

        return $type === '' ? ['type' => 'string'] : ['type' => 'string', 'const' => $type, 'example' => $type];
    }

    /**
     * The type the resource gives its records, or an empty string when only a record can tell.
     */
    private function typeOf(Resource $resource): string
    {
        $class = $this->recordClass($resource);

        if ($class === null) {
            return method_exists($resource, 'attributes') ? $resource->resolveType() : '';
        }

        $reflection = new ReflectionClass($class);

        return $reflection->isFinal() || ($reflection->isInstantiable() && $reflection->isSubclassOf(Model::class))
            ? $resource->resolveType($reflection->isSubclassOf(Model::class) ? new $class() : $reflection->newInstanceWithoutConstructor())
            : $resource->resolveType();
    }

    /**
     * The class of the records: the resource's `$model`, or else what its attributes() takes.
     *
     * @return class-string|null
     */
    private function recordClass(Resource $resource): string | null
    {
        $class = $resource->getModel();

        if ($class === '' && method_exists($resource, 'attributes')) {
            $type = (new ReflectionMethod($resource, 'attributes')->getParameters()[0] ?? null)?->getType();
            $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
        }

        return class_exists($class) && ! enum_exists($class) ? $class : null;
    }

    /**
     * Whether a relationship holds many records, going by the return type of the model's method. Null when that
     * doesn't tell.
     */
    private function isToMany(Resource $resource, string $relationship): bool | null
    {
        $class = $this->recordClass($resource);

        if ($class === null || ! method_exists($class, $relationship)) {
            return null;
        }

        $type = new ReflectionMethod($class, $relationship)->getReturnType();

        if (! $type instanceof ReflectionNamedType) {
            return null;
        }

        foreach ([HasMany::class, BelongsToMany::class, HasManyThrough::class, MorphMany::class] as $toMany) {
            if (is_a($type->getName(), $toMany, true)) {
                return true;
            }
        }

        foreach ([BelongsTo::class, HasOne::class, HasOneThrough::class, MorphOne::class] as $toOne) {
            if (is_a($type->getName(), $toOne, true)) {
                return false;
            }
        }

        return null;
    }

    /**
     * Turn the shorthands and classes in a definition, at any depth, into OpenAPI.
     *
     * @param array<string, mixed>|string $definition
     *
     * @return array<string, mixed>
     */
    private function normalize(array | string $definition): array
    {
        if (is_string($definition)) {
            return $this->typeToOpenApi($definition);
        }

        if (isset($definition['properties'])) {
            $definition['properties'] = array_map($this->normalize(...), $definition['properties']);
        }

        foreach (['items', 'additionalProperties'] as $keyword) {
            if (isset($definition[$keyword]) && ! is_bool($definition[$keyword])) {
                $definition[$keyword] = $this->normalize($definition[$keyword]);
            }
        }

        foreach (['anyOf', 'oneOf'] as $keyword) {
            if (isset($definition[$keyword])) {
                $definition[$keyword] = array_map($this->normalize(...), $definition[$keyword]);
            }
        }

        return $definition;
    }

    /**
     * Infer OpenAPI properties from an Eloquent model's casts and columns.
     *
     * @return array<string, array<string, mixed>>
     */
    private function inferPropertiesFromModel(Model $model): array
    {
        $properties = [];
        $casts = $model->getCasts();

        foreach ($casts as $column => $cast) {
            if (in_array($column, ['id', 'password', 'remember_token'], true)) {
                continue;
            }

            $properties[$column] = $this->castToOpenApi($cast);
        }

        return $properties;
    }

    /**
     * Convert a Laravel cast type to an OpenAPI type.
     *
     * @return array<string, mixed>
     */
    private function castToOpenApi(string $cast): array
    {
        return match (true) {
            $cast === 'int'   || $cast === 'integer' => ['type' => 'integer'],
            $cast === 'float' || $cast === 'double' || $cast === 'decimal' => ['type' => 'number'],
            str_starts_with($cast, 'decimal:') => ['type' => 'number'],
            $cast === 'bool' || $cast === 'boolean' => ['type' => 'boolean'],
            $cast === 'string' => ['type' => 'string'],
            $cast === 'array' || $cast === 'json' || $cast === 'collection' => ['type' => 'object'],
            $cast === 'date' => ['type' => 'string', 'format' => 'date'],
            $cast === 'datetime' || $cast === 'immutable_date' || $cast === 'immutable_datetime' => ['type' => 'string', 'format' => 'date-time'],
            $cast === 'timestamp' => ['type' => 'integer'],
            $cast === 'encrypted' => ['type' => 'string'],
            enum_exists($cast) => $this->enumToOpenApi($cast),
            default => ['type' => 'string'],
        };
    }

    /**
     * Convert a shorthand type string to an OpenAPI type.
     *
     * @return array<string, mixed>
     */
    private function typeToOpenApi(string $type): array
    {
        if (str_starts_with($type, '?')) {
            return $this->nullable($this->typeToOpenApi(mb_substr($type, 1)));
        }

        if (is_subclass_of($type, Resource::class)) {
            return ['$ref' => "#/components/schemas/{$this->schemaName($type)}"];
        }

        if (enum_exists($type)) {
            return $this->enumToOpenApi($type);
        }

        return match ($type) {
            'string' => ['type' => 'string'],
            'integer', 'int' => ['type' => 'integer'],
            'number', 'float', 'double' => ['type' => 'number'],
            'boolean', 'bool' => ['type' => 'boolean'],
            'array' => ['type' => 'array', 'items' => ['type' => 'string']],
            'object' => ['type' => 'object'],
            'date' => ['type' => 'string', 'format' => 'date'],
            'datetime' => ['type' => 'string', 'format' => 'date-time'],
            default => ['type' => 'string'],
        };
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private function nullable(array $schema): array
    {
        if (! isset($schema['type'])) {
            return Schema::nullable($schema);
        }

        $schema['type'] = [$schema['type'], 'null'];

        if (isset($schema['enum'])) {
            $schema['enum'][] = null;
        }

        return $schema;
    }

    /**
     * Convert a PHP enum to an OpenAPI type with enum values.
     *
     * @param class-string $enumClass
     *
     * @return array<string, mixed>
     */
    private function enumToOpenApi(string $enumClass): array
    {
        if (! enum_exists($enumClass)) {
            return ['type' => 'string'];
        }

        $cases = $enumClass::cases();
        $values = array_map(fn ($case) => $case->value ?? $case->name, $cases);

        $type = isset($cases[0]->value) && is_int($cases[0]->value) ? 'integer' : 'string';

        return [
            'type' => $type,
            'enum' => $values,
        ];
    }

    /**
     * Resolve the OpenAPI type for a filter.
     *
     * @return array<string, mixed>
     */
    private function resolveFilterType(mixed $filter): array
    {
        if (is_string($filter)) {
            $filter = new $filter();
        }

        return match (true) {
            $filter instanceof DateFilter => ['type' => 'string', 'format' => 'date'],
            $filter instanceof ExactFilter => ['type' => 'string'],
            $filter instanceof PartialFilter => ['type' => 'string'],
            default => ['type' => 'string'],
        };
    }
}
