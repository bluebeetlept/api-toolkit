<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Feature\Parsers;

use BlueBeetle\ApiToolkit\Parsers\Filters\ColumnFilter;
use BlueBeetle\ApiToolkit\Parsers\Filters\LikePattern;
use BlueBeetle\ApiToolkit\Parsers\Filters\PartialFilter;
use BlueBeetle\ApiToolkit\Parsers\Filters\SearchFilter;
use BlueBeetle\ApiToolkit\Parsers\PageParser;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;
use Illuminate\Http\Request;

it('takes % and _ in a value literally', function () {
    expect(LikePattern::containing('50%_off\\'))->toBe('%50\\%\\_off\\\\%');
});

it('matches filters on the value as typed, not as a wildcard', function (callable $apply) {
    $query = Product::query();

    $apply($query);

    expect($query->getQuery()->wheres[0]['value'] ?? $query->getQuery()->wheres[0]['query']->wheres[0]['value'])->toBe('%\\%%');
})->with([
    'partial' => [fn ($query) => (new PartialFilter())->apply($query, 'name', '%')],
    'search' => [fn ($query) => (new SearchFilter(['name']))->apply($query, 'q', '%')],
    'column like' => [fn ($query) => (new ColumnFilter())->apply($query, 'name', ['like' => '%'])],
]);

it('ignores a partial or like filter that is not text', function () {
    $query = Product::query();

    (new PartialFilter())->apply($query, 'name', ['a']);
    (new ColumnFilter())->apply($query, 'name', ['like' => ['a']]);

    expect($query->getQuery()->wheres)->toBe([]);
});

it('reads a cursor only when it is text', function () {
    $parser = new PageParser();

    expect($parser->getCursor(Request::create('/', 'GET', ['page' => ['cursor' => ['x']]])))->toBeNull()
        ->and($parser->getCursor(Request::create('/', 'GET', ['page' => ['cursor' => 'abc']])))->toBe('abc')
    ;
});
