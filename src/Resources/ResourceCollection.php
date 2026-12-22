<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Resources;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final readonly class ResourceCollection
{
    /**
     * @param class-string<resource> $resourceClass
     */
    public function __construct(
        private iterable $data,
        private string $resourceClass,
        private Request | null $request = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $resource = app($this->resourceClass)->withRequest($this->request);
        $items = $this->resolveItems();

        $result = [
            'data' => $items->map(fn (mixed $item): array => $resource->toArray($item))->all(),
        ];

        $included = (new IncludedResources($resource, $this->request))->for($items);

        if ($included !== []) {
            $result['included'] = $included;
        }

        $paginationMeta = $this->resolvePaginationMeta();

        if ($paginationMeta !== []) {
            $result['meta'] = $paginationMeta;
            $result['links'] = $this->resolvePaginationLinks();
        }

        return $result;
    }

    private function resolveItems(): Collection
    {
        if ($this->data instanceof LengthAwarePaginator || $this->data instanceof CursorPaginator) {
            return Collection::make($this->data->items());
        }

        return Collection::make($this->data);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvePaginationMeta(): array
    {
        if ($this->data instanceof LengthAwarePaginator) {
            return [
                'page' => [
                    'currentPage' => $this->data->currentPage(),
                    'lastPage' => $this->data->lastPage(),
                    'perPage' => $this->data->perPage(),
                    'total' => $this->data->total(),
                ],
            ];
        }

        if ($this->data instanceof CursorPaginator) {
            return [
                'page' => [
                    'perPage' => $this->data->perPage(),
                    'hasMore' => $this->data->hasMorePages(),
                ],
            ];
        }

        return [];
    }

    /**
     * @return array<string, string|null>
     */
    private function resolvePaginationLinks(): array
    {
        if ($this->data instanceof LengthAwarePaginator) {
            return [
                'first' => $this->data->url(1),
                'last' => $this->data->url($this->data->lastPage()),
                'prev' => $this->data->previousPageUrl(),
                'next' => $this->data->nextPageUrl(),
            ];
        }

        /** @var CursorPaginator $cursor */
        $cursor = $this->data;

        return [
            'prev' => $cursor->previousPageUrl(),
            'next' => $cursor->nextPageUrl(),
        ];
    }
}
