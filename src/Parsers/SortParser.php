<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Parsers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final readonly class SortParser
{
    /**
     * @param list<string> $allowed
     * @param string|null  $default Default sort field (prefix with - for desc, e.g. "-created_at")
     */
    public function __construct(
        private array $allowed = [],
        private string | null $default = null,
    ) {
    }

    /**
     * Sorts by the requested fields the resource allows (none, when it allows none), or else by the default, which
     * comes from code and is applied as given.
     */
    public function apply(Request $request, Builder $query): Builder
    {
        if ($this->isRequested($request)) {
            foreach ($this->fields($this->requested($request)) as [$field, $direction]) {
                if (in_array($field, $this->allowed, true)) {
                    $query->orderBy($field, $direction);
                }
            }

            return $query;
        }

        if ($this->default !== null) {
            foreach ($this->fields($this->default) as [$field, $direction]) {
                $query->orderBy($field, $direction);
            }
        }

        return $query;
    }

    /**
     * The requested fields the resource does not allow.
     *
     * @return list<string>
     */
    public function unknown(Request $request): array
    {
        if (! $this->isRequested($request)) {
            return [];
        }

        $unknown = [];

        foreach ($this->fields($this->requested($request)) as [$field]) {
            if (! in_array($field, $this->allowed, true)) {
                $unknown[] = $field;
            }
        }

        return array_values(array_unique($unknown));
    }

    /**
     * A sort given as anything but a comma-separated list or a list of fields, such as sort[a][]=name.
     */
    public function isMalformed(Request $request): bool
    {
        $sort = $request->query('sort');

        return $sort !== null && ! is_string($sort) && ! $this->isListOfFields($sort);
    }

    private function isRequested(Request $request): bool
    {
        return $this->requested($request) !== '';
    }

    private function requested(Request $request): string
    {
        $sort = $request->query('sort');

        return match (true) {
            is_string($sort) => $sort,
            $this->isListOfFields($sort) => implode(',', $sort),
            default => '',
        };
    }

    /**
     * @phpstan-assert-if-true array<array-key, string> $sort
     */
    private function isListOfFields(mixed $sort): bool
    {
        return is_array($sort) && $sort !== [] && array_all($sort, static fn (mixed $field): bool => is_string($field));
    }

    /**
     * @return list<array{0: string, 1: 'asc'|'desc'}>
     */
    private function fields(string $sort): array
    {
        $fields = [];

        foreach (explode(',', $sort) as $field) {
            $field = mb_trim($field);

            if ($field === '' || $field === '-') {
                continue;
            }

            $fields[] = str_starts_with($field, '-') ? [mb_substr($field, 1), 'desc'] : [$field, 'asc'];
        }

        return $fields;
    }
}
