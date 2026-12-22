<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;

final class WithTagsProductResource extends Resource
{
    protected string $model = Product::class;

    public function attributes(Product $product): array
    {
        return ['tag_names' => $product->tags->pluck('name')->all()];
    }

    public function relationships(): array
    {
        return ['category' => WithProductsCategoryResource::class];
    }

    public function with(): array
    {
        return ['tags'];
    }
}
