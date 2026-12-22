<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Feature\OpenApi;

use BlueBeetle\ApiToolkit\OpenApi\Attributes\ApiResource;
use BlueBeetle\ApiToolkit\OpenApi\DocumentBuilder;
use BlueBeetle\ApiToolkit\OpenApi\EndpointDefinition;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubEmptyFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubListFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubMinMaxFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubNestedFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubNoIncludesFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubNoRulesMethodRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubObjectRuleFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubOptionalFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubPipeRulesFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubShowFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubThrowingFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubTypedFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\ScannerStubCreateRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\OpenApiStubResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\ProductResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\SchemaStubPriceResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\SchemaStubProductResource;

function makeListEndpoint(): EndpointDefinition
{
    return new EndpointDefinition(
        path: '/api/v1/stubs',
        httpMethods: ['GET'],
        resourceClass: OpenApiStubResource::class,
        isList: true,
        controllerClass: 'App\Controllers\StubController',
        methodName: 'index',
        formRequestClass: null,
        routeName: null,
    );
}

it('builds a valid OpenAPI 3.1 document', function () {
    $builder = new DocumentBuilder(
        title: 'Test API',
        version: '2.0.0',
        description: 'A test API',
    );

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: true,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'index',
            formRequestClass: null,
            routeName: 'api.v1.stubs.index',
        ),
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: null,
            routeName: 'api.v1.stubs.show',
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['openapi'])->toBe('3.1.0');
    expect($document['info']['title'])->toBe('Test API');
    expect($document['info']['version'])->toBe('2.0.0');
    expect($document['info']['description'])->toBe('A test API');
});

it('generates paths for list endpoints', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: true,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'index',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths'])->toHaveKey('/api/v1/stubs');
    expect($document['paths']['/api/v1/stubs'])->toHaveKey('get');
    expect($document['paths']['/api/v1/stubs']['get'])->toHaveKey('parameters');
});

it('generates paths for single resource endpoints', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $path = $document['paths']['/api/v1/stubs/{stub}'];

    expect($path)->toHaveKey('get');
    expect($path)->toHaveKey('parameters');
    expect($path['parameters'][0]['name'])->toBe('stub');
    expect($path['parameters'][0]['in'])->toBe('path');
});

it('registers resource schemas in components', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: true,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'index',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['components']['schemas'])->toHaveKey('OpenApiStub');
    expect($document['components']['schemas'])->toHaveKey('OpenApiStubCollection');
    expect($document['components']['schemas'])->toHaveKey('JsonApiError');
});

it('generates correct tags', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: true,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'index',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs']['get']['tags'])->toBe(['Open Api Stubs']);
});

it('gives POST endpoints a 201 status when the code does not show one', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $responses = $document['paths']['/api/v1/stubs']['post']['responses'];

    expect($responses)->toHaveKey('201');
    expect($responses)->toHaveKey('422');
});

it('gives DELETE endpoints a 204 status when the code does not show one', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['DELETE'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'destroy',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $responses = $document['paths']['/api/v1/stubs/{stub}']['delete']['responses'];

    expect($responses)->toHaveKey('204');
});

it('omits description when empty', function () {
    $builder = new DocumentBuilder(title: 'API', version: '1.0.0', description: '');

    $document = $builder->build([makeListEndpoint()]);

    expect($document['info'])->not->toHaveKey('description');
});

it('omits servers when empty', function () {
    $builder = new DocumentBuilder(servers: []);

    $document = $builder->build([makeListEndpoint()]);

    expect($document)->not->toHaveKey('servers');
});

it('omits security when empty', function () {
    $builder = new DocumentBuilder(security: []);

    $document = $builder->build([makeListEndpoint()]);

    expect($document)->not->toHaveKey('security');
});

it('omits securitySchemes when empty', function () {
    $builder = new DocumentBuilder(securitySchemes: []);

    $document = $builder->build([makeListEndpoint()]);

    expect($document['components'])->not->toHaveKey('securitySchemes');
});

it('does not duplicate tags for same resource', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        makeListEndpoint(),
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $tagNames = array_column($document['tags'], 'name');
    expect($tagNames)->toHaveCount(1);
    expect($tagNames[0])->toBe('Open Api Stubs');
});

it('omits operationId when route has no name', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: true,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'index',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs']['get'])->not->toHaveKey('operationId');
});

it('generates PUT/PATCH summary', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['PUT', 'PATCH'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'update',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs/{stub}']['put']['summary'])->toBe('Update Open Api Stub');
    expect($document['paths']['/api/v1/stubs/{stub}']['patch']['summary'])->toBe('Update Open Api Stub');
});

it('generates DELETE summary', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['DELETE'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'destroy',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs/{stub}']['delete']['summary'])->toBe('Delete Open Api Stub');
});

it('converts optional path parameters', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub?}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths'])->toHaveKey('/api/v1/stubs/{stub}');
});

it('generates path parameter description matching resource name', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $params = $document['paths']['/api/v1/stubs/{stub}']['parameters'];
    expect($params[0])->toHaveKey('description');
});

it('generates non-matching path parameter description', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{category_id}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $params = $document['paths']['/api/v1/stubs/{category_id}']['parameters'];
    expect($params[0]['description'])->toContain('Category Id');
});

it('builds request body from form request rules', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $requestBody = $document['paths']['/api/v1/stubs']['post']['requestBody'];

    expect($requestBody['required'])->toBeTrue();
    $schema = $requestBody['content']['application/json']['schema'];
    expect($schema['type'])->toBe('object');
    expect($schema['properties'])->toHaveKey('name');
    expect($schema['properties'])->toHaveKey('email');
    expect($schema['required'])->toContain('name');
});

it('maps form rules to OpenAPI types', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubTypedFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $schema = $document['paths']['/api/v1/stubs']['post']['requestBody']['content']['application/json']['schema'];
    $props = $schema['properties'];

    expect($props['age']['type'])->toBe('integer');
    expect($props['active']['type'])->toBe('boolean');
    expect($props['email']['type'])->toBe('string');
    expect($props['email']['format'])->toBe('email');
    expect($props['website']['type'])->toBe('string');
    expect($props['website']['format'])->toBe('uri');
    expect($props['birthday']['type'])->toBe('string');
    expect($props['birthday']['format'])->toBe('date');
    expect($props['tags']['type'])->toBe('array');
    // OpenAPI 3.1 has no `nullable`; null joins the type instead
    expect($props['description']['type'])->toBe(['string', 'null']);
});

it('maps min and max rules to schema constraints', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubMinMaxFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $props = $document['paths']['/api/v1/stubs']['post']['requestBody']['content']['application/json']['schema']['properties'];

    expect($props['name']['minLength'])->toBe(3);
    expect($props['name']['maxLength'])->toBe(255);
});

it('describes nested dot-notation rules as the items they belong to', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubNestedFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $props = $document['paths']['/api/v1/stubs']['post']['requestBody']['content']['application/json']['schema']['properties'];

    expect($props)->not->toHaveKey('items.*.name');
    expect($props['items']['type'])->toBe('array');
    expect($props['items']['items']['properties']['name']['type'])->toBe('string');
    expect($props['items']['items']['required'])->toBe(['name']);
});

it('omits request body when form request has no rules', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubEmptyFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs']['post'])->not->toHaveKey('requestBody');
});

it('includes 422 for PUT/PATCH endpoints', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['PUT'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'update',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $responses = $document['paths']['/api/v1/stubs/{stub}']['put']['responses'];

    expect($responses)->toHaveKey('422');
    expect($responses)->toHaveKey('401');
    expect($responses)->toHaveKey('404');
});

it('does not include 404 response for list endpoints', function () {
    $builder = new DocumentBuilder();

    $document = $builder->build([makeListEndpoint()]);

    $responses = $document['paths']['/api/v1/stubs']['get']['responses'];

    expect($responses)->not->toHaveKey('404');
});

it('handles rules as pipe-delimited strings', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubPipeRulesFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $props = $document['paths']['/api/v1/stubs']['post']['requestBody']['content']['application/json']['schema']['properties'];

    expect($props['age']['type'])->toBe('integer');
});

it('generates list GET summary', function () {
    $builder = new DocumentBuilder();

    $document = $builder->build([makeListEndpoint()]);

    expect($document['paths']['/api/v1/stubs']['get']['summary'])->toBe('List Open Api Stubs');
});

it('generates single GET summary', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs/{stub}']['get']['summary'])->toBe('Get Open Api Stub');
});

it('leaves the type open when only a rule object knows it', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubObjectRuleFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $props = $document['paths']['/api/v1/stubs']['post']['requestBody']['content']['application/json']['schema']['properties'];
    expect($props['name'])->not->toHaveKey('type');
});

it('generates default summary for unknown HTTP method', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['OPTIONS'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'options',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs']['options']['summary'])->toBe('OPTIONS Open Api Stub');
});

it('handles formRequest that throws on instantiation', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubThrowingFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs']['post'])->not->toHaveKey('requestBody');
});

it('handles formRequest without rules method', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubNoRulesMethodRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs']['post'])->not->toHaveKey('requestBody');
});

it('generates POST summary', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: null,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    expect($document['paths']['/api/v1/stubs']['post']['summary'])->toBe('Create Open Api Stub');
});

it('omits required array when no fields are required', function () {
    $builder = new DocumentBuilder();

    $endpoints = [
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['POST'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'store',
            formRequestClass: DocBuilderStubOptionalFormRequest::class,
            routeName: null,
        ),
    ];

    $document = $builder->build($endpoints);

    $schema = $document['paths']['/api/v1/stubs']['post']['requestBody']['content']['application/json']['schema'];
    expect($schema)->not->toHaveKey('required');
});

it('adds a list request\'s own query parameters, each name once', function () {
    $document = (new DocumentBuilder(title: 'Test API', version: '1.0.0'))->build([
        new EndpointDefinition(
            path: '/api/v1/stubs',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: true,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'index',
            formRequestClass: DocBuilderStubListFormRequest::class,
            routeName: null,
        ),
    ]);

    $parameters = collect($document['paths']['/api/v1/stubs']['get']['parameters']);

    expect($parameters->pluck('name')->duplicates())->toBeEmpty()
        ->and($parameters->where('name', 'include'))->toHaveCount(1)
        ->and($parameters->firstWhere('name', 'archived')['description'])->toBe('Only archived stubs (true), or only the others (false).')
    ;
});

it('documents the includes of a single record from its resource', function (string $method, string | null $formRequest, array $includes) {
    $document = (new DocumentBuilder(title: 'Test API', version: '1.0.0'))->build([
        new EndpointDefinition(
            path: '/api/v1/products/{product}',
            httpMethods: [$method],
            resourceClass: ProductResource::class,
            isList: false,
            controllerClass: 'App\Controllers\ProductController',
            methodName: 'show',
            formRequestClass: $formRequest,
            routeName: null,
        ),
    ]);

    $parameters = collect($document['paths']['/api/v1/products/{product}'][mb_strtolower($method)]['parameters'] ?? []);

    expect($parameters->where('name', 'include')->pluck('description')->all())->toBe($includes);
})->with([
    'a read' => ['GET', null, ['Include related resources. Comma-separated. Allowed: category, tags']],
    'a write' => ['PATCH', null, []],
    'a read whose request allows none' => ['GET', DocBuilderStubNoIncludesFormRequest::class, []],
]);

it('documents the includes a single-record request allows', function () {
    $document = (new DocumentBuilder(title: 'Test API', version: '1.0.0'))->build([
        new EndpointDefinition(
            path: '/api/v1/stubs/{stub}',
            httpMethods: ['GET'],
            resourceClass: OpenApiStubResource::class,
            isList: false,
            controllerClass: 'App\Controllers\StubController',
            methodName: 'show',
            formRequestClass: DocBuilderStubShowFormRequest::class,
            routeName: null,
        ),
    ]);

    $include = collect($document['paths']['/api/v1/stubs/{stub}']['get']['parameters'])->firstWhere('name', 'include');

    expect($include['in'])->toBe('query')
        ->and($include['description'])->toBe('Include related resources. Comma-separated. Allowed: category, supplier')
        ->and($include['schema'])->toBe(['type' => 'string', 'example' => 'category'])
    ;
});

function makeAnsweringEndpoint(string $httpMethod, int | null $status = null, array $answers = [], string | null $formRequest = null): EndpointDefinition
{
    return new EndpointDefinition(
        path: '/api/v1/products/{product}',
        httpMethods: [$httpMethod],
        resourceClass: SchemaStubProductResource::class,
        isList: false,
        controllerClass: 'App\Controllers\ProductController',
        methodName: '__invoke',
        formRequestClass: $formRequest,
        routeName: null,
        status: $status,
        answers: $answers,
    );
}

it('answers with the status the code shows', function (string $method) {
    $responses = new DocumentBuilder()->build([makeAnsweringEndpoint($method, status: 200)])['paths']['/api/v1/products/{product}'][mb_strtolower($method)]['responses'];

    expect($responses)->toHaveKey('200')->not->toHaveKeys(['201'])->not->toHaveKeys(['204']);
    expect($responses['200']['content']['application/vnd.api+json']['schema']['$ref'])->toBe('#/components/schemas/SchemaStubProductResponse');
})->with(['POST', 'DELETE']);

it('describes every answer an endpoint declares', function () {
    $document = new DocumentBuilder()->build([makeAnsweringEndpoint('GET', status: 200, answers: [
        new ApiResource(SchemaStubPriceResource::class, wrapped: false),
        new ApiResource(SchemaStubPriceResource::class, status: 202, list: true, wrapped: false),
        new ApiResource(SchemaStubProductResource::class, status: 203, list: true),
    ])]);

    $references = array_map(
        static fn (array $response): string | null => $response['content']['application/vnd.api+json']['schema']['$ref'] ?? null,
        $document['paths']['/api/v1/products/{product}']['get']['responses'],
    );

    expect($references[200])->toBe('#/components/schemas/SchemaStubPriceResponse');
    expect($references[202])->toBe('#/components/schemas/SchemaStubPriceList');
    expect($references[203])->toBe('#/components/schemas/SchemaStubProductList');
    expect($document['components']['schemas'])->toHaveKeys(['SchemaStubPriceResponse', 'SchemaStubPriceList', 'SchemaStubProductList']);
});

it('has a schema for every reference', function () {
    $document = new DocumentBuilder()->build([makeAnsweringEndpoint('GET')]);

    preg_match_all('~"#/components/(\w+)/(\w+)"~', json_encode($document, JSON_UNESCAPED_SLASHES), $references, PREG_SET_ORDER);

    expect($references)->not->toBeEmpty();

    foreach ($references as [, $kind, $name]) {
        expect($document['components'][$kind])->toHaveKey($name);
    }
});

it('lists a 403 for an endpoint with a form request', function (string | null $formRequest, bool $listed) {
    $responses = new DocumentBuilder()->build([makeAnsweringEndpoint('POST', formRequest: $formRequest)])['paths']['/api/v1/products/{product}']['post']['responses'];

    expect(isset($responses['403']))->toBe($listed);
})->with([
    'with' => [ScannerStubCreateRequest::class, true],
    'without' => [null, false],
]);

it('describes an answer that can be null', function () {
    $document = new DocumentBuilder()->build([makeAnsweringEndpoint('POST', status: 200, answers: [
        new ApiResource(SchemaStubProductResource::class, nullable: true),
    ])]);

    expect($document['paths']['/api/v1/products/{product}']['post']['responses']['200']['content']['application/vnd.api+json']['schema']['$ref'])
        ->toBe('#/components/schemas/SchemaStubProductNullableResponse')
    ;
    expect($document['components']['schemas']['SchemaStubProductNullableResponse']['properties']['data'])
        ->toBe(['anyOf' => [['$ref' => '#/components/schemas/SchemaStubProduct'], ['type' => 'null']]])
    ;
});
