<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Feature\Parsers;

use BlueBeetle\ApiToolkit\Parsers\SortParser;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;
use Illuminate\Http\Request;

it('sorts ascending by default', function () {
    $parser = new SortParser(allowed: ['name']);

    $request = Request::create('/', 'GET', ['sort' => 'name']);
    $query = Product::query();

    $parser->apply($request, $query);

    $orders = $query->getQuery()->orders ?? [];
    expect($orders)->toHaveCount(1);
    expect($orders[0]['column'])->toBe('name');
    expect($orders[0]['direction'])->toBe('asc');
});

it('sorts descending with dash prefix', function () {
    $parser = new SortParser(allowed: ['created_at']);

    $request = Request::create('/', 'GET', ['sort' => '-created_at']);
    $query = Product::query();

    $parser->apply($request, $query);

    $orders = $query->getQuery()->orders ?? [];
    expect($orders)->toHaveCount(1);
    expect($orders[0]['column'])->toBe('created_at');
    expect($orders[0]['direction'])->toBe('desc');
});

it('handles multiple sort fields', function () {
    $parser = new SortParser(allowed: ['name', 'created_at']);

    $request = Request::create('/', 'GET', ['sort' => '-created_at,name']);
    $query = Product::query();

    $parser->apply($request, $query);

    $orders = $query->getQuery()->orders ?? [];
    expect($orders)->toHaveCount(2);
    expect($orders[0]['column'])->toBe('created_at');
    expect($orders[0]['direction'])->toBe('desc');
    expect($orders[1]['column'])->toBe('name');
    expect($orders[1]['direction'])->toBe('asc');
});

it('ignores disallowed sort fields', function () {
    $parser = new SortParser(allowed: ['name']);

    $request = Request::create('/', 'GET', ['sort' => 'secret_column']);
    $query = Product::query();

    $parser->apply($request, $query);

    $orders = $query->getQuery()->orders ?? [];
    expect($orders)->toBeEmpty();
});

it('applies default sort when no sort parameter', function () {
    $parser = new SortParser(allowed: ['created_at'], default: '-created_at');

    $request = Request::create('/');
    $query = Product::query();

    $parser->apply($request, $query);

    $orders = $query->getQuery()->orders ?? [];
    expect($orders)->toHaveCount(1);
    expect($orders[0]['column'])->toBe('created_at');
    expect($orders[0]['direction'])->toBe('desc');
});

it('does nothing when no sort and no default', function () {
    $parser = new SortParser(allowed: ['name']);

    $request = Request::create('/');
    $query = Product::query();

    $parser->apply($request, $query);

    $orders = $query->getQuery()->orders ?? [];
    expect($orders)->toBeEmpty();
});

it('skips empty sort fields from trailing commas', function () {
    $parser = new SortParser(allowed: ['name', 'code']);

    $request = Request::create('/', 'GET', ['sort' => 'name,,code']);
    $query = Product::query();

    $parser->apply($request, $query);

    $orders = $query->getQuery()->orders ?? [];
    expect($orders)->toHaveCount(2);
    expect($orders[0]['column'])->toBe('name');
    expect($orders[1]['column'])->toBe('code');
});

it('sorts by nothing requested when no field is allowed', function () {
    $parser = new SortParser();

    $request = Request::create('/', 'GET', ['sort' => 'hash']);
    $query = Product::query();

    $parser->apply($request, $query);

    expect($query->getQuery()->orders ?? [])->toBeEmpty()
        ->and($parser->unknown($request))->toBe(['hash'])
    ;
});

it('lists the requested fields that are not allowed, once each', function () {
    $parser = new SortParser(allowed: ['name']);

    $request = Request::create('/', 'GET', ['sort' => 'name,-secret,secret,metadata->x']);

    expect($parser->unknown($request))->toBe(['secret', 'metadata->x']);
});

it('applies the default sort as given, whatever is allowed', function () {
    $parser = new SortParser(default: '-created_at');

    $query = Product::query();
    $parser->apply(Request::create('/'), $query);

    expect($query->getQuery()->orders[0] ?? null)->toBe(['column' => 'created_at', 'direction' => 'desc']);
});

it('takes the fields as a list as well as comma-separated', function () {
    $parser = new SortParser(allowed: ['name', 'created_at']);

    $request = Request::create('/', 'GET', ['sort' => ['-created_at', 'name', 'secret']]);
    $query = Product::query();

    $parser->apply($request, $query);

    expect($parser->isMalformed($request))->toBeFalse()
        ->and($parser->unknown($request))->toBe(['secret'])
        ->and(array_map(fn (array $order): array => [$order['column'], $order['direction']], $query->getQuery()->orders ?? []))
        ->toBe([['created_at', 'desc'], ['name', 'asc']])
    ;
});

it('treats a sort that is neither a list of fields nor comma-separated as malformed, and sorts by nothing from it', function (mixed $sort) {
    $parser = new SortParser(allowed: ['name']);

    $request = Request::create('/', 'GET', ['sort' => $sort]);
    $query = Product::query();

    $parser->apply($request, $query);

    expect($parser->isMalformed($request))->toBeTrue()
        ->and($parser->unknown($request))->toBe([])
        ->and($query->getQuery()->orders ?? [])->toBeEmpty()
    ;
})->with([
    'nested lists' => [[['name']]],
    'keyed lists' => [['a' => ['name']]],
]);
