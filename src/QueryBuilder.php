<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit;

use BlueBeetle\ApiToolkit\Http\SuccessResponse;
use BlueBeetle\ApiToolkit\Pagination\CursorPaginator;
use BlueBeetle\ApiToolkit\Pagination\OffsetPaginator;
use BlueBeetle\ApiToolkit\Parsers\FilterParser;
use BlueBeetle\ApiToolkit\Parsers\Filters\Filter;
use BlueBeetle\ApiToolkit\Parsers\IncludeParser;
use BlueBeetle\ApiToolkit\Parsers\PageParser;
use BlueBeetle\ApiToolkit\Parsers\SortParser;
use BlueBeetle\ApiToolkit\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class QueryBuilder
{
    /**
     * @var class-string<resource>|null
     */
    private string | null $resourceClass = null;

    private Resource | null $resourceInstance = null;

    /**
     * @var array<string, class-string<Filter>|Filter>|null
     */
    private array | null $filters = null;

    /**
     * @var list<string>|null
     */
    private array | null $sorts = null;

    private string | null $defaultSort = null;

    /**
     * @var list<string>|null
     */
    private array | null $includes = null;

    private bool $defaultSortOverridden = false;

    private function __construct(private readonly Builder $query, private readonly Request $request)
    {
    }

    /**
     * @param Builder|class-string<Model> $subject
     */
    public static function for(string | Builder $subject, Request $request): self
    {
        $query = $subject instanceof Builder ? $subject : $subject::query();

        return new self($query, $request);
    }

    /**
     * @param class-string<resource> $resourceClass
     */
    public function fromResource(string $resourceClass): self
    {
        $this->resourceClass = $resourceClass;

        return $this;
    }

    /**
     * @param array<string, class-string<Filter>|Filter> $filters
     */
    public function allowedFilters(array $filters): self
    {
        $this->filters = $filters;

        return $this;
    }

    /**
     * @param list<string> $sorts
     */
    public function allowedSorts(array $sorts): self
    {
        $this->sorts = $sorts;

        return $this;
    }

    public function defaultSort(string $sort): self
    {
        $this->defaultSort = $sort;
        $this->defaultSortOverridden = true;

        return $this;
    }

    /**
     * @param list<string> $includes
     */
    public function allowedIncludes(array $includes): self
    {
        $this->includes = $includes;

        return $this;
    }

    public function paginate(): SuccessResponse
    {
        $this->applyAll();

        $pageParser = app(PageParser::class);
        $data = (new OffsetPaginator($pageParser))->paginate($this->request, $this->query);

        return $this->toSuccessResponse($data);
    }

    public function cursor(): SuccessResponse
    {
        $this->applyAll();

        $pageParser = app(PageParser::class);
        $data = (new CursorPaginator($pageParser))->paginate($this->request, $this->query);

        return $this->toSuccessResponse($data);
    }

    public function get(): SuccessResponse
    {
        $this->applyAll();

        return $this->toSuccessResponse($this->query->get());
    }

    public function apply(): static
    {
        $this->applyAll();

        return $this;
    }

    public function getQuery(): Builder
    {
        return $this->query;
    }

    private function toSuccessResponse(mixed $data): SuccessResponse
    {
        $response = new SuccessResponse(
            data: $data,
            resource: $this->resourceClass,
        );

        $response->withRequest($this->request);

        return $response;
    }

    private function applyAll(): void
    {
        $this->applyFilters();
        $this->applySorts();
        $this->applyIncludes();
    }

    private function applyFilters(): void
    {
        $filters = $this->resolveFilters();

        if ($filters === []) {
            return;
        }

        (new FilterParser($filters))->apply($this->request, $this->query);
    }

    /**
     * @throws ValidationException when a requested sort is malformed or not one the resource allows
     */
    private function applySorts(): void
    {
        $sorts = $this->resolveSorts();
        $defaultSort = $this->resolveDefaultSort();

        $parser = new SortParser(
            allowed: $sorts,
            default: $defaultSort,
        );

        if ($parser->isMalformed($this->request)) {
            throw ValidationException::withMessages([
                'sort' => 'The sort must be a comma-separated list of fields or a list of fields.',
            ]);
        }

        $unknown = $parser->unknown($this->request);

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'sort' => sprintf('The [%s] is not a valid sort value.', implode(',', $unknown)),
            ]);
        }

        $parser->apply($this->request, $this->query);
    }

    /**
     * @throws ValidationException when an include is not one the resource allows
     */
    private function applyIncludes(): void
    {
        $includes = $this->resolveIncludes();
        $parser = new IncludeParser($includes);
        $unknown = $parser->unknown($this->request);

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'include' => sprintf('The [%s] is not a valid include value.', implode(',', $unknown)),
            ]);
        }

        $requested = $includes === [] ? [] : $parser->parse($this->request);

        $this->query->with($this->resolveResource()?->eagerLoads($requested) ?? $requested);
    }

    private function resolveResource(): Resource | null
    {
        if ($this->resourceInstance !== null) {
            return $this->resourceInstance;
        }

        $resourceClass = $this->resourceClass
            ?? Resource::resolveResourceClass($this->query->getModel(), $this->request->path());

        if ($resourceClass !== null) {
            $this->resourceClass = $resourceClass;
            $this->resourceInstance = app($resourceClass)->withRequest($this->request);

            return $this->resourceInstance;
        }

        return null;
    }

    /**
     * @return array<string, class-string<Filter>|Filter>
     */
    private function resolveFilters(): array
    {
        if ($this->filters !== null) {
            return $this->filters;
        }

        return $this->resolveResource()?->allowedFilters() ?? [];
    }

    /**
     * @return list<string>
     */
    private function resolveSorts(): array
    {
        if ($this->sorts !== null) {
            return $this->sorts;
        }

        return $this->resolveResource()?->allowedSorts() ?? [];
    }

    private function resolveDefaultSort(): string | null
    {
        if ($this->defaultSortOverridden) {
            return $this->defaultSort;
        }

        return $this->resolveResource()?->defaultSort();
    }

    /**
     * @return list<string>
     */
    private function resolveIncludes(): array
    {
        if ($this->includes !== null) {
            return $this->includes;
        }

        return $this->resolveResource()?->allowedIncludes() ?? [];
    }
}
