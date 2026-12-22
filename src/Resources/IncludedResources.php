<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Resources;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final readonly class IncludedResources
{
    public function __construct(
        private Resource $resource,
        private Request | null $request = null,
    ) {
    }

    /**
     * The related records loaded on the items, each type and id once.
     *
     * @param iterable<mixed>   $items
     * @param list<string>|null $only  the relationships to include, or null for every loaded one
     *
     * @return list<array<string, mixed>>
     */
    public function for(iterable $items, array | null $only = null): array
    {
        $included = [];
        $seen = [];

        foreach ($this->resource->relationships() as $name => $relatedResourceClass) {
            if ($only !== null && ! in_array($name, $only, true)) {
                continue;
            }

            $relatedResource = app($relatedResourceClass)->withRequest($this->request);

            foreach ($items as $item) {
                if (! $item instanceof Model || ! $item->relationLoaded($name)) {
                    continue;
                }

                $related = $item->getRelation($name);

                if ($related === null) {
                    continue;
                }

                $relatedItems = $related instanceof EloquentCollection
                    ? $related
                    : Collection::make([$related]);

                foreach ($relatedItems as $relatedItem) {
                    $type = $relatedResource->resolveType($relatedItem);
                    $id = $relatedResource->resolveId($relatedItem);
                    $key = $type.':'.$id;

                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;
                    $included[] = $relatedResource->toArray($relatedItem);
                }
            }
        }

        return $included;
    }
}
