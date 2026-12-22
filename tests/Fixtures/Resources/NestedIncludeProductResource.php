<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;

final class NestedIncludeProductResource extends Resource
{
    protected string $model = Product::class;

    public function attributes(Product $product): array
    {
        return ['name' => $product->name];
    }

    public function relationships(): array
    {
        return ['category' => CategoryResource::class, 'tags' => TagResource::class];
    }

    public function allowedIncludes(): array
    {
        return ['category', 'category.products'];
    }
}
