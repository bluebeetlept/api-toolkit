<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\OpenApi\Attributes;

use Attribute;
use BlueBeetle\ApiToolkit\Resources\Resource;

/**
 * Names the resource an endpoint answers with, for the OpenAPI generator. On a
 * method it covers that endpoint; on a controller, every endpoint in it. It wins
 * over anything the generator would work out from the code.
 *
 * Repeat it for an endpoint with more than one successful answer; the first one
 * names the endpoint.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class ApiResource
{
    /**
     * @param class-string<resource> $resource
     * @param int|null               $status   the status it answers with, when the code does not show it
     * @param bool                   $list     whether `data` is a list that isn't paginated
     * @param bool                   $wrapped  whether each record has its type, id and attributes; without them, the
     *                                         record is what the resource's schema() describes and nothing around it
     * @param bool                   $nullable whether `data` can be null, when there is no record to answer with
     */
    public function __construct(
        public string $resource,
        public int | null $status = null,
        public bool $list = false,
        public bool $wrapped = true,
        public bool $nullable = false,
    ) {
    }
}
