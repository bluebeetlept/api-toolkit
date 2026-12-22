<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Resources;

use BadMethodCallException;
use BlueBeetle\ApiToolkit\Parsers\FieldParser;
use BlueBeetle\ApiToolkit\Parsers\Filters\Filter;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * @template TModel
 *
 * Child classes should implement the following methods with their own type hints:
 *
 * - attributes(MyModel $model): array       (required)
 * - self(MyModel $model): string|null        (optional)
 * - links(MyModel $model): array             (optional)
 * - meta(MyModel $model): array              (optional)
 */
class Resource
{
    /**
     * @var (Closure(mixed, Request|null): string)|null
     */
    private static Closure | null $idResolver = null;

    /**
     * @var (Closure(mixed, Request|null): string)|null
     */
    private static Closure | null $typeResolver = null;

    /**
     * Model-to-resource class map.
     *
     * @var array<class-string, class-string<resource>>
     */
    private static array $resourceMap = [];

    /**
     * Model-to-resource class maps for some paths only, by `Str::is()` pattern.
     *
     * @var array<string, array<class-string, class-string<resource>>>
     */
    private static array $pathResourceMaps = [];

    /**
     * The model class this resource represents.
     * When set to an Eloquent model, the JSON:API type is derived from its table name.
     *
     * @var class-string<TModel>
     */
    protected string $model = '';

    /**
     * Override the JSON:API type. When empty, derived from the model's table name.
     */
    protected string $type = '';

    /**
     * The current request instance, available in all methods via $this->request.
     */
    protected Request | null $request = null;

    /**
     * Cached parsed sparse fieldsets for the current request.
     *
     * @var array<string, list<string>>|null
     */
    private array | null $parsedFields = null;

    /**
     * Register a global callback to resolve the resource ID.
     *
     * @param Closure(mixed, Request|null): string $callback
     */
    public static function resolveIdUsing(Closure $callback): void
    {
        self::$idResolver = $callback;
    }

    /**
     * Register a global callback to resolve the resource type.
     *
     * @param Closure(mixed, Request|null): string $callback
     */
    public static function resolveTypeUsing(Closure $callback): void
    {
        self::$typeResolver = $callback;
    }

    /**
     * Register a model-to-resource class map, for every path or only for those matching a `Str::is()` pattern, such
     * as one API version's (`v2/*`). A model a path's own map leaves out falls back to the map for every path.
     *
     * @param array<class-string, class-string<resource>> $map
     */
    public static function map(array $map, string | null $for = null): void
    {
        if ($for === null) {
            self::$resourceMap = array_merge(self::$resourceMap, $map);

            return;
        }

        self::$pathResourceMaps[$for] = array_merge(self::$pathResourceMaps[$for] ?? [], $map);
    }

    /**
     * Resolve the resource class for a given model or class name, on the path it is answered at when there is one.
     *
     * @return class-string<resource>|null
     */
    public static function resolveResourceClass(mixed $model, string | null $path = null): string | null
    {
        if (! is_object($model) && ! is_string($model)) {
            return null;
        }

        $class = is_object($model) ? $model::class : $model;

        if ($path !== null) {
            foreach (array_reverse(self::$pathResourceMaps) as $pattern => $map) {
                if (isset($map[$class]) && Str::is($pattern, mb_ltrim($path, '/'))) {
                    return $map[$class];
                }
            }
        }

        return self::$resourceMap[$class] ?? null;
    }

    /**
     * Reset global resolvers and resource map (useful for testing).
     */
    public static function resetResolvers(): void
    {
        self::$idResolver = null;
        self::$typeResolver = null;
        self::$resourceMap = [];
        self::$pathResourceMaps = [];
    }

    public static function make(mixed ...$data): array | null
    {
        return app(static::class)->toArray(...$data);
    }

    public function withRequest(Request | null $request): static
    {
        $this->request = $request;
        $this->parsedFields = null;

        return $this;
    }

    /**
     * @param TModel|null $model
     */
    public function toArray($model = null): array | null
    {
        if ($model === null) {
            return null;
        }

        $delegate = $this->delegateFor($model);

        if ($delegate !== null) {
            return $delegate->toArray($model);
        }

        if (! method_exists($this, 'attributes')) {
            throw new BadMethodCallException(
                static::class.' must implement an attributes() method.',
            );
        }

        $type = $this->resolveType($model);
        $attributes = $this->attributes($model);

        if ($this->request !== null) {
            $attributes = $this->applySparseFieldsets($type, $attributes);
        }

        return [
            'type' => $type,
            'id' => $this->resolveId($model),
            'attributes' => $attributes,
            'relationships' => $this->resolveRelationships($model),
            'links' => $this->resolveLinks($model),
            'meta' => $this->resolveMeta($model),
        ];
    }

    /**
     * Define the OpenAPI schema for this resource's attributes.
     * Override to provide explicit type definitions for OpenAPI generation.
     * When empty, types are inferred from the model's casts and columns.
     *
     * A type is a shorthand ('string'), a resource or enum class, any of them after a '?' when it can be null, or a
     * full OpenAPI definition, which the Schema class helps to write.
     *
     * @return array<string, array<string, mixed>|string>
     */
    public function schema(): array
    {
        return [];
    }

    /**
     * Define the resource relationships.
     * Maps relationship name to Resource class.
     *
     * @return array<string, class-string<resource>>
     */
    public function relationships(): array
    {
        return [];
    }

    /**
     * Define the relationships the attributes read, loaded together with the resource and wherever it is included.
     * Give a name, or a name with a closure constraining its query, as in Eloquent's own with().
     *
     * @return array<int|string, Closure|string>
     */
    public function with(): array
    {
        return [];
    }

    /**
     * The relationships to load for a request's includes: the includes themselves, and those that this resource and
     * the included ones read.
     *
     * @param list<string> $includes
     *
     * @return array<int|string, Closure|string>
     */
    final public function eagerLoads(array $includes): array
    {
        $loads = [...$includes, ...$this->with()];

        foreach ($includes as $include) {
            $resource = $this;
            $path = '';

            foreach (explode('.', $include) as $name) {
                $resourceClass = $resource->relationships()[$name] ?? null;

                if ($resourceClass === null) {
                    break;
                }

                $resource = app($resourceClass);
                $path .= $name.'.';

                foreach ($resource->with() as $key => $value) {
                    if ($value instanceof Closure) {
                        $loads[$path.$key] = $value;
                    } else {
                        $loads[] = $path.$value;
                    }
                }
            }
        }

        return $loads;
    }

    /**
     * Define the allowed filters for this resource.
     *
     * @return array<string, class-string<Filter>|Filter>
     */
    public function allowedFilters(): array
    {
        return [];
    }

    /**
     * Define the allowed sort fields for this resource.
     *
     * @return list<string>
     */
    public function allowedSorts(): array
    {
        return [];
    }

    /**
     * Define the default sort for this resource.
     */
    public function defaultSort(): string | null
    {
        return null;
    }

    /**
     * Define the allowed includes for this resource.
     * Defaults to the keys of relationships() if not overridden.
     *
     * @return list<string>
     */
    public function allowedIncludes(): array
    {
        return array_keys($this->relationships());
    }

    /**
     * @return class-string<TModel>|string
     */
    public function getModel(): string
    {
        return $this->model;
    }

    public function resolveType($model = null): string
    {
        $delegate = $this->delegateFor($model);

        if ($delegate !== null) {
            return $delegate->resolveType($model);
        }

        if ($this->type !== '') {
            return $this->type;
        }

        if (self::$typeResolver !== null && $model !== null) {
            return (self::$typeResolver)($model, $this->request);
        }

        if ($this->model !== '') {
            return (new $this->model())->getTable();
        }

        if ($model instanceof Model) {
            return $model->getTable();
        }

        if ($model !== null) {
            return Str::snake(class_basename($model), '-');
        }

        return '';
    }

    public function resolveId($model): string
    {
        if (self::$idResolver !== null) {
            return (self::$idResolver)($model, $this->request);
        }

        if ($model instanceof Model) {
            return (string) $model->getKey();
        }

        if (is_object($model) && property_exists($model, 'id')) {
            return (string) $model->id;
        }

        throw new RuntimeException(
            sprintf(
                'Unable to resolve ID for [%s] in resource [%s]. Define an id property or register a global resolver with Resource::resolveIdUsing().',
                get_debug_type($model),
                static::class,
            ),
        );
    }

    /**
     * A resource that declares no attributes of its own stands in for a
     * polymorphic relationship: the model decides which resource renders it.
     */
    private function delegateFor(mixed $model): self | null
    {
        if ($model === null || method_exists($this, 'attributes')) {
            return null;
        }

        $resourceClass = self::resolveResourceClass($model, $this->request?->path());

        if ($resourceClass === null || $resourceClass === static::class) {
            return null;
        }

        return app($resourceClass)->withRequest($this->request);
    }

    /**
     * @param mixed $model
     *
     * @return array<string, string>
     */
    private function resolveLinks($model): array
    {
        $links = [];

        if (method_exists($this, 'self')) {
            $self = $this->self($model);

            if ($self !== null) {
                $links['self'] = $self;
            }
        }

        if (method_exists($this, 'links')) {
            $links = array_merge($links, $this->links($model));
        }

        return $links;
    }

    /**
     * @param mixed $model
     *
     * @return array<string, mixed>
     */
    private function resolveMeta($model): array
    {
        if (method_exists($this, 'meta')) {
            return $this->meta($model);
        }

        return [];
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private function applySparseFieldsets(string $type, array $attributes): array
    {
        $parser = new FieldParser();

        if ($this->parsedFields === null) {
            $this->parsedFields = $parser->parse($this->request);
        }

        return $parser->filter($attributes, $this->parsedFields[$type] ?? null);
    }

    /**
     * @param mixed $model
     *
     * @return array<string, array{data: array|null}>
     */
    private function resolveRelationships($model): array
    {
        $resolved = [];

        foreach ($this->relationships() as $name => $resourceClass) {
            if (! $model instanceof Model || ! $model->relationLoaded($name)) {
                continue;
            }

            $related = $model->getRelation($name);

            if ($related === null) {
                $resolved[$name] = ['data' => null];

                continue;
            }

            if ($related instanceof \Illuminate\Database\Eloquent\Collection) {
                $resource = app($resourceClass)->withRequest($this->request);
                $resolved[$name] = [
                    'data' => $related->map(fn (mixed $item): array => [
                        'type' => $resource->resolveType($item),
                        'id' => $resource->resolveId($item),
                    ])->all(),
                ];

                continue;
            }

            $resource = app($resourceClass)->withRequest($this->request);
            $resolved[$name] = [
                'data' => [
                    'type' => $resource->resolveType($related),
                    'id' => $resource->resolveId($related),
                ],
            ];
        }

        return $resolved;
    }
}
