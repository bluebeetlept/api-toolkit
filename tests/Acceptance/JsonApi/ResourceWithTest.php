<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Acceptance\JsonApi;

use BlueBeetle\ApiToolkit\Http\Response;
use BlueBeetle\ApiToolkit\QueryBuilder;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Category;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Tag;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\WithTagsProductResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Model::preventLazyLoading();

    Route::get('/api/v1/products', fn () => QueryBuilder::for(Product::class, request())
        ->fromResource(WithTagsProductResource::class)
        ->paginate());

    Route::get('/api/v1/products/{product}', fn (string $product, Response $response) => $response
        ->success(Product::where('public_id', $product)->firstOrFail(), WithTagsProductResource::class)
        ->respond());

    Route::get('/api/v1/loaded-products/{product}', fn (string $product, Response $response) => $response
        ->success(Product::where('public_id', $product)->firstOrFail()->load('category'), WithTagsProductResource::class)
        ->respond());
});

afterEach(fn () => Model::preventLazyLoading(false));

function productInItsOwnCategory(string $id): Product
{
    $category = Category::create(['public_id' => "c-{$id}", 'name' => $id, 'slug' => $id]);
    $product = Product::create(['public_id' => $id, 'name' => $id, 'code' => $id, 'status' => 'active', 'category_id' => $category->id]);
    $product->tags()->attach(Tag::create(['public_id' => "t-{$id}", 'name' => "tag-{$id}"]));

    Product::create(['public_id' => "{$id}-old", 'name' => $id, 'code' => "{$id}-old", 'status' => 'inactive', 'category_id' => $category->id]);

    return $product;
}

it('loads what the resource and the included one read', function (string $path) {
    productInItsOwnCategory('p1');

    $response = $this->getJson("/api/v1/{$path}include=category");

    $response->assertStatus(200);

    $record = $response->json('data.0') ?? $response->json('data');

    expect($record['attributes']['tag_names'])->toBe(['tag-p1'])
        ->and(array_keys($record['relationships']))->toBe(['category'])
        ->and($response->json('included.0.attributes.active_codes'))->toBe(['p1'])
    ;
})->with([
    'a list' => 'products?',
    'a single record' => 'products/p1?',
    'a single record whose include is loaded already' => 'loaded-products/p1?',
]);

it('loads what the resource reads when nothing is included', function (string $path) {
    productInItsOwnCategory('p1');

    $response = $this->getJson("/api/v1/{$path}");

    $response->assertStatus(200);
    $response->assertJsonMissingPath('included');

    expect(($response->json('data.0') ?? $response->json('data'))['attributes']['tag_names'])->toBe(['tag-p1']);
})->with([
    'a list' => 'products',
    'a single record' => 'products/p1',
]);

it('takes no more queries for more records', function () {
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/products?include=category')->assertStatus(200);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    productInItsOwnCategory('p1');
    $before = $queries();

    productInItsOwnCategory('p2');
    productInItsOwnCategory('p3');

    expect($queries())->toBe($before);
});
