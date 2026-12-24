<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Feature\Console;

use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Controllers\ScannerStubMappedListController;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Controllers\ScannerStubUnreadableController;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Controllers\StubListController;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Controllers\StubShowController;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Requests\DocBuilderStubThrowingFormRequest;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\ProductResource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Resources\ProductV2Resource;
use Illuminate\Support\Facades\Route;

afterEach(function () {
    $files = [
        public_path('openapi.json'),
        public_path('custom-output.json'),
        public_path('openapi.v1.json'),
        public_path('openapi.v2.json'),
    ];

    foreach ($files as $file) {
        if (file_exists($file)) {
            unlink($file);
        }
    }

    Resource::resetResolvers();
});

it('warns when no endpoints are found', function () {
    $this->artisan('api-toolkit:openapi')
        ->expectsOutputToContain('No API Toolkit endpoints found')
        ->assertSuccessful()
    ;

    expect(public_path('openapi.json'))->not->toBeFile();
});

it('generates openapi.json with default output path', function () {
    registerRoutes();

    $this->artisan('api-toolkit:openapi')
        ->expectsOutputToContain('endpoint(s)')
        ->expectsOutputToContain('OpenAPI spec written to')
        ->assertSuccessful()
    ;

    expect(public_path('openapi.json'))->toBeFile();

    $content = json_decode(file_get_contents(public_path('openapi.json')), true);
    expect($content['openapi'])->toBe('3.1.0');
});

it('warns about a request whose rules it cannot read, and still writes the document', function () {
    registerRoutes();
    Route::post('/api/v1/products', [ScannerStubUnreadableController::class, '__invoke']);

    $this->artisan('api-toolkit:openapi')
        ->expectsOutputToContain('Could not read '.DocBuilderStubThrowingFormRequest::class.'::rules(), so its fields are left out: Cannot instantiate')
        ->assertSuccessful()
    ;

    $content = json_decode(file_get_contents(public_path('openapi.json')), true);
    expect($content['paths']['/api/v1/products']['post'])->not->toHaveKey('requestBody');
});

it('does not warn when every request can be read', function () {
    registerRoutes();

    $this->artisan('api-toolkit:openapi')->doesntExpectOutputToContain('Could not read')->assertSuccessful();
});

it('generates to custom output path', function () {
    registerRoutes();

    $customPath = public_path('custom-output.json');

    $this->artisan('api-toolkit:openapi', ['--output' => $customPath])
        ->expectsOutputToContain('OpenAPI spec written to')
        ->assertSuccessful()
    ;

    expect($customPath)->toBeFile();

    $content = json_decode(file_get_contents($customPath), true);
    expect($content['openapi'])->toBe('3.1.0');
});

it('generates pretty-printed JSON with --pretty flag', function () {
    registerRoutes();

    $this->artisan('api-toolkit:openapi', ['--pretty' => true])
        ->assertSuccessful()
    ;

    $raw = file_get_contents(public_path('openapi.json'));
    expect($raw)->toContain("\n");
    expect($raw)->toContain('    ');
});

it('generates compact JSON without --pretty flag', function () {
    registerRoutes();

    $this->artisan('api-toolkit:openapi')
        ->assertSuccessful()
    ;

    $raw = file_get_contents(public_path('openapi.json'));
    expect($raw)->not->toContain("\n");
});

it('reads openapi config values', function () {
    $this->app['config']->set('api-toolkit.openapi', [
        'title' => 'My Custom API',
        'description' => 'Custom description',
        'servers' => [['url' => 'https://custom.example.com']],
        'security_schemes' => [
            'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
        ],
        'security' => [['bearerAuth' => []]],
        'documents' => [
            'v2' => ['version' => '2.5.0', 'output' => public_path('openapi.json')],
        ],
    ]);

    registerRoutes();

    $this->artisan('api-toolkit:openapi', ['--pretty' => true])
        ->assertSuccessful()
    ;

    $content = json_decode(file_get_contents(public_path('openapi.json')), true);
    expect($content['info']['title'])->toBe('My Custom API');
    expect($content['info']['version'])->toBe('2.5.0');
    expect($content['info']['description'])->toBe('Custom description');
    expect($content['servers'][0]['url'])->toBe('https://custom.example.com');
    expect($content['components']['securitySchemes'])->toHaveKey('bearerAuth');
    expect($content['security'])->toBe([['bearerAuth' => []]]);
});

it('uses app name as fallback title', function () {
    $this->app['config']->set('app.name', 'Fallback App');
    $this->app['config']->set('api-toolkit.openapi', ['documents' => ['v1' => ['output' => public_path('openapi.json')]]]);

    registerRoutes();

    $this->artisan('api-toolkit:openapi')
        ->assertSuccessful()
    ;

    $content = json_decode(file_get_contents(public_path('openapi.json')), true);
    expect($content['info']['title'])->toBe('Fallback App');
});

it('reports the correct endpoint count', function () {
    registerRoutes();

    $this->artisan('api-toolkit:openapi')
        ->expectsOutputToContain('Found 2 endpoint(s)')
        ->assertSuccessful()
    ;
});

it('writes one file per configured document', function () {
    registerVersions();

    $this->artisan('api-toolkit:openapi')->assertSuccessful();

    $v1 = json_decode(file_get_contents(public_path('openapi.v1.json')), true);
    $v2 = json_decode(file_get_contents(public_path('openapi.v2.json')), true);

    expect($v1['info'])->toBe(['title' => 'Shop', 'version' => '1.4.0'])
        ->and($v2['info'])->toBe(['title' => 'Shop', 'version' => '2.0.0'])
        ->and(array_keys($v1['paths']))->toBe(['/v1/products'])
        ->and(array_keys($v2['paths']))->toBe(['/v2/products'])
        ->and($v2['servers'])->toBe($v1['servers'])
        ->and($v1['components']['schemas']['Product']['properties']['attributes']['properties'])->toHaveKey('name')
        ->and($v2['components']['schemas']['ProductV2']['properties']['attributes']['properties'])->toBe(['title' => ['type' => 'string']])
        ->and(public_path('openapi.json'))->not->toBeFile()
    ;
});

it('writes only the document it is given', function () {
    registerVersions();

    $this->artisan('api-toolkit:openapi', ['document' => 'v2', '--output' => public_path('custom-output.json')])
        ->assertSuccessful()
    ;

    $content = json_decode(file_get_contents(public_path('custom-output.json')), true);

    expect($content['info']['version'])->toBe('2.0.0')
        ->and(public_path('openapi.v1.json'))->not->toBeFile()
        ->and(public_path('openapi.v2.json'))->not->toBeFile()
    ;
});

it('fails when no documents are configured', function () {
    config()->set('api-toolkit.openapi', ['title' => 'Shop', 'paths' => ['v1/*']]);

    $this->artisan('api-toolkit:openapi')
        ->expectsOutputToContain('No OpenAPI documents are configured.')
        ->assertFailed()
    ;
});

it('fails for a document that is not configured', function () {
    registerVersions();

    $this->artisan('api-toolkit:openapi', ['document' => 'v3'])
        ->expectsOutputToContain('No OpenAPI document named [v3] is configured.')
        ->assertFailed()
    ;
});

it('fails when several documents would go to one output', function () {
    registerVersions();

    $this->artisan('api-toolkit:openapi', ['--output' => public_path('custom-output.json')])
        ->expectsOutputToContain('Name the one to write to --output.')
        ->assertFailed()
    ;

    expect(public_path('custom-output.json'))->not->toBeFile();
});

function registerVersions(): void
{
    config()->set('api-toolkit.openapi', [
        'title' => 'Shop',
        'servers' => [['url' => 'https://api.example.com']],
        'documents' => [
            'v1' => ['version' => '1.4.0', 'paths' => ['v1/*']],
            'v2' => ['version' => '2.0.0', 'paths' => ['v2/*']],
        ],
    ]);

    Resource::map([Product::class => ProductResource::class]);
    Resource::map([Product::class => ProductV2Resource::class], for: 'v2/*');

    Route::get('/v1/products', ScannerStubMappedListController::class);
    Route::get('/v2/products', ScannerStubMappedListController::class);
}

function registerRoutes(): void
{
    Route::get('/api/v1/products', [StubListController::class, '__invoke'])
        ->name('api.v1.products.index')
    ;

    Route::get('/api/v1/products/{product}', [StubShowController::class, '__invoke'])
        ->name('api.v1.products.show')
    ;
}
