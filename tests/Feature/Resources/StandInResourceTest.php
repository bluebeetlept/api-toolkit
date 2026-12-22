<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Feature\Resources;

use BlueBeetle\ApiToolkit\OpenApi\SchemaBuilder;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Category;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\StandInCategoryResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\StandInHolderResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\StandInResource;
use Closure;
use stdClass;

function makeStandInProduct(): Product
{
    $category = Category::create(['public_id' => 'c1', 'name' => 'Tools', 'slug' => 'tools']);

    return Product::create(['public_id' => 'p1', 'name' => 'Hammer', 'code' => 'H1', 'price_in_cents' => 1000, 'featured' => false, 'category_id' => $category->getKey()]);
}

it('shows the record it stands for', function () {
    $product = makeStandInProduct();

    expect(StandInResource::make($product))->toEqual(StandInCategoryResource::make($product->category));
    expect(new StandInResource()->resolveType($product))->toBe('categories');
    expect(new StandInResource()->resolveId($product))->toBe((string) $product->category->getKey());
});

it('loads what the other resource reads, under the relationship', function () {
    $loads = new StandInHolderResource()->eagerLoads(['parent']);

    expect($loads)->toContain('parent', 'parent.category.products');
    expect($loads['parent.category'])->toBeInstanceOf(Closure::class);
});

it('has the schema of the resource it stands for', function () {
    $schemas = new SchemaBuilder();

    expect($schemas->schemaName(StandInResource::class))->toBe('StandInCategory');
    expect($schemas->components(StandInResource::class))->toEqual($schemas->components(StandInCategoryResource::class));
});

it('gives an empty attribute declared as an object as one', function () {
    $attributes = StandInResource::make(makeStandInProduct())['attributes'];

    expect($attributes['settings'])->toEqual(new stdClass());
    expect($attributes['names'])->toEqual(new stdClass());
});
