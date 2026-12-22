<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;

final class ProductV2Resource extends Resource
{
    protected string $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function attributes(Product $product): array
    {
        return [
            'title' => $product->name,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function schema(): array
    {
        return [
            'title' => 'string',
        ];
    }
}
