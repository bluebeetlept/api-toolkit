<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Controllers;

use BlueBeetle\ApiToolkit\Http\Response;
use BlueBeetle\ApiToolkit\OpenApi\Attributes\ApiResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\ProductResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\SchemaStubPriceResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class ScannerStubStatusController
{
    public function usual(Product $product, Response $response): JsonResponse
    {
        return $response->success($product, ProductResource::class)->respond();
    }

    public function number(Product $product, Response $response): JsonResponse
    {
        return $response->success($product, ProductResource::class)->respond(201);
    }

    public function constant(Product $product, Response $response): JsonResponse
    {
        return $response->success($product, ProductResource::class)->withStatus(SymfonyResponse::HTTP_ACCEPTED)->respond();
    }

    public function afterAnError(Product $product, Response $response): JsonResponse
    {
        if (! $product->exists) {
            return $response->error('Gone')->withStatus(SymfonyResponse::HTTP_GONE)->respond();
        }

        return $response->success($product, ProductResource::class)->respond(202);
    }

    #[ApiResource(ProductResource::class)]
    public function nothing(Product $product, Response $response): SymfonyResponse
    {
        return $response->noContent();
    }

    #[ApiResource(SchemaStubPriceResource::class, status: 200, list: true, wrapped: false)]
    #[ApiResource(SchemaStubPriceResource::class, status: 202, wrapped: false)]
    public function many(Product $product, Response $response): JsonResponse
    {
        return $response->success([['cents' => 100]])->respond();
    }
}
