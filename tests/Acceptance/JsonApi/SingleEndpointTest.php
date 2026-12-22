<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Acceptance\JsonApi;

use BlueBeetle\ApiToolkit\Http\Response;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Category;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Tag;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\NestedIncludeProductResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\ProductResource;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/api/v1/products/{product}', function (string $product, Response $response) {
        $product = Product::where('public_id', $product)->firstOrFail();
        $product->load(['category', 'tags']);

        return $response->success($product, ProductResource::class)->respond();
    })->where('product', '[a-zA-Z0-9-]+');

    Route::match(['GET', 'PATCH'], '/api/v1/unloaded-products/{product}', fn (string $product, Response $response) => $response
        ->success(Product::where('public_id', $product)->firstOrFail(), ProductResource::class)
        ->respond());

    Route::get('/api/v1/nested-products/{product}', fn (string $product, Response $response) => $response
        ->success(Product::where('public_id', $product)->firstOrFail(), NestedIncludeProductResource::class)
        ->respond());
});

it('returns a valid JSON:API single resource response', function () {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    Product::create([
        'public_id' => 'p1',
        'name' => 'Widget',
        'code' => 'W01',
        'description' => 'A fine widget',
        'status' => 'active',
        'price_in_cents' => 999,
        'featured' => true,
        'category_id' => $category->id,
    ]);

    $response = $this->getJson('/api/v1/products/p1');

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'application/vnd.api+json');

    $response->assertJsonStructure([
        'data' => ['type', 'id', 'attributes', 'relationships', 'links', 'meta'],
    ]);

    $response->assertJsonPath('data.type', 'products');
    $response->assertJsonPath('data.id', (string) Product::where('public_id', 'p1')->first()->id);
    $response->assertJsonPath('data.attributes.name', 'Widget');
    $response->assertJsonPath('data.attributes.code', 'W01');
    $response->assertJsonPath('data.attributes.description', 'A fine widget');
    $response->assertJsonPath('data.attributes.status', 'active');
    $response->assertJsonPath('data.attributes.price_in_cents', 999);
    $response->assertJsonPath('data.attributes.featured', true);
});

it('includes loaded relationships in response', function () {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => $category->id]);

    $response = $this->getJson('/api/v1/products/p1');

    $response->assertStatus(200);
    $response->assertJsonPath('data.relationships.category.data.type', 'categories');
    $response->assertJsonPath('data.relationships.category.data.id', (string) $category->id);
});

it('returns the related records the request includes, and only those', function (string $include, array $types) {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    $tag = Tag::create(['public_id' => 't1', 'name' => 'Sale']);
    $product = Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => $category->id]);
    $product->tags()->attach($tag->id);

    $response = $this->getJson('/api/v1/products/p1?include='.$include);

    $response->assertStatus(200);

    expect($response->json('included.*.type'))->toBe($types);
})->with([
    'one' => ['category', ['categories']],
    'a many-to-many one' => ['tags', ['tags']],
    'several' => ['category,tags', ['categories', 'tags']],
]);

it('serializes an included record like any other', function () {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => $category->id]);

    $response = $this->getJson('/api/v1/products/p1?include=category&fields[categories]=name');

    $response->assertJsonPath('included.0.id', (string) $category->id);
    $response->assertJsonPath('included.0.attributes', ['name' => 'Electronics']);
});

it('has no included records when the request asks for none, or for one that is not there', function (string $query) {
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => null]);

    $response = $this->getJson('/api/v1/products/p1'.$query);

    $response->assertStatus(200);
    $response->assertJsonMissingPath('included');
})->with([
    'no include' => '',
    'an empty relationship' => '?include=category',
]);

it('leaves out the loaded relationships when the request asks for none', function () {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => $category->id]);

    $this->getJson('/api/v1/products/p1')->assertJsonMissingPath('included');
});

it('loads the includes a controller has not loaded', function () {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => $category->id]);

    $response = $this->getJson('/api/v1/unloaded-products/p1?include=category,tags');

    $response->assertStatus(200);

    expect($response->json('included.*.type'))->toBe(['categories'])
        ->and(array_keys($response->json('data.relationships')))->toBe(['category', 'tags'])
    ;
});

it('refuses an include the resource does not allow', function (string $path, string $include) {
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01']);

    $response = $this->getJson("/api/v1/{$path}/p1?include={$include}");

    $response->assertStatus(422);
    $response->assertJsonPath('errors.include.0', "The [{$include}] is not a valid include value.");
})->with([
    'an unknown one' => ['products', 'secret'],
    'a relationship left out of its allowed includes' => ['nested-products', 'tags'],
    'a nested one' => ['products', 'category.products'],
]);

it('does not load or refuse an include on a write', function () {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => $category->id]);

    $response = $this->patchJson('/api/v1/unloaded-products/p1?include=category,secret');

    $response->assertStatus(200);
    $response->assertJsonMissingPath('included');
});

it('includes the relationship a nested include starts from', function () {
    $category = Category::create(['public_id' => 'c1', 'name' => 'Electronics', 'slug' => 'electronics']);
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => $category->id]);

    $response = $this->getJson('/api/v1/nested-products/p1?include=category.products');

    $response->assertStatus(200);
    $response->assertJsonCount(1, 'included');
    $response->assertJsonPath('included.0.type', 'categories');
});

it('includes self link', function () {
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01']);

    $response = $this->getJson('/api/v1/products/p1');

    $response->assertStatus(200);
    $response->assertJsonPath('data.links.self', '/api/v1/products/p1');
    $response->assertJsonPath('data.links.category', '/api/v1/products/p1/category');
});

it('includes resource meta', function () {
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'status' => 'active']);

    $response = $this->getJson('/api/v1/products/p1');

    $response->assertStatus(200);
    $response->assertJsonPath('data.meta.is_available', true);
});

it('handles null relationships', function () {
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01', 'category_id' => null]);

    $response = $this->getJson('/api/v1/products/p1');

    $response->assertStatus(200);
    $response->assertJsonPath('data.relationships.category.data', null);
});

it('returns null data for success with null', function () {
    Route::get('/api/v1/empty', function (Response $response) {
        return $response->success()->respond();
    });

    $response = $this->getJson('/api/v1/empty');

    $response->assertStatus(200);
    $response->assertJsonPath('data', null);
});

it('returns custom status code', function () {
    Route::post('/api/v1/products', function (Response $response) {
        $product = Product::create(['public_id' => 'p1', 'name' => 'New', 'code' => 'N01']);

        return $response->success($product, ProductResource::class)->respond(201);
    });

    $response = $this->postJson('/api/v1/products');

    $response->assertStatus(201);
    $response->assertJsonPath('data.type', 'products');
});

it('merges response-level meta', function () {
    Route::get('/api/v1/products-with-meta/{product}', function (string $product, Response $response) {
        $product = Product::where('public_id', $product)->firstOrFail();

        return $response
            ->success($product, ProductResource::class)
            ->meta(['request_id' => 'req-123'])
            ->respond()
        ;
    })->where('product', '[a-zA-Z0-9-]+');

    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01']);

    $response = $this->getJson('/api/v1/products-with-meta/p1');

    $response->assertStatus(200);
    $response->assertJsonPath('meta.request_id', 'req-123');
});

it('answers each request with its own fields', function () {
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01']);

    $this->getJson('/api/v1/products/p1?fields[products]=name')->assertJsonMissingPath('data.attributes.code');
    $this->getJson('/api/v1/products/p1')->assertJsonPath('data.attributes.code', 'W01');
});

it('writes what is empty as an object', function () {
    Product::create(['public_id' => 'p1', 'name' => 'Widget', 'code' => 'W01']);

    $content = (string) $this->getJson('/api/v1/unloaded-products/p1?fields[products]=none')->getContent();

    expect($content)->toContain('"attributes":{}', '"relationships":{}');
});
