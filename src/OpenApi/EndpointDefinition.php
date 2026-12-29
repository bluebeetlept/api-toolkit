<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\OpenApi;

use BlueBeetle\ApiToolkit\OpenApi\Attributes\ApiResource;
use BlueBeetle\ApiToolkit\Resources\Resource;

final readonly class EndpointDefinition
{
    /**
     * @param list<string>           $httpMethods
     * @param class-string<resource> $resourceClass
     * @param class-string|null      $formRequestClass
     * @param int|null               $status           the status it answers with, or null for the method's usual one
     * @param list<ApiResource>      $answers          the successful answers it declares
     */
    public function __construct(
        public string $path,
        public array $httpMethods,
        public string $resourceClass,
        public bool $isList,
        public string $controllerClass,
        public string $methodName,
        public string | null $formRequestClass,
        public string | null $routeName,
        public int | null $status = null,
        public array $answers = [],
        public bool $hasPageNumber = true,
        public bool $hasPageCursor = true,
    ) {
    }
}
