<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Console;

use BlueBeetle\ApiToolkit\OpenApi\DocumentBuilder;
use BlueBeetle\ApiToolkit\OpenApi\RouteScanner;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;

final class GenerateOpenApiCommand extends Command
{
    protected $signature = 'api-toolkit:openapi
        {document? : Only this one of the configured documents, such as v1}
        {--output= : Output file path}
        {--pretty : Pretty print the JSON output}';

    protected $description = 'Generate an OpenAPI 3.1 specification from your API Toolkit resources';

    public function handle(RouteScanner $scanner, Config $config): int
    {
        $documents = $this->documents($config);
        $name = $this->argument('document');

        if ($documents === []) {
            $this->error('No OpenAPI documents are configured. List them in api-toolkit.openapi.documents.');

            return self::FAILURE;
        }

        if ($name !== null) {
            if (! isset($documents[$name])) {
                $this->error("No OpenAPI document named [{$name}] is configured.");

                return self::FAILURE;
            }

            $documents = [$name => $documents[$name]];
        }

        if ($this->option('output') !== null && count($documents) > 1) {
            $this->error('Several OpenAPI documents are configured. Name the one to write to --output.');

            return self::FAILURE;
        }

        foreach ($documents as $document) {
            if (! $this->generate($scanner, $document)) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * The configured documents, by name, each on top of the settings they share.
     *
     * @return array<string, array<string, mixed>>
     */
    private function documents(Config $config): array
    {
        /** @var array<string, mixed> $shared */
        $shared = $config->get('api-toolkit.openapi', []);

        /** @var array<string, array<string, mixed>> $documents */
        $documents = $shared['documents'] ?? [];

        unset($shared['documents']);

        foreach ($documents as $name => $document) {
            $documents[$name] = [
                'title' => $config->get('app.name', 'API'),
                'output' => public_path("openapi.{$name}.json"),
                ...$shared,
                ...$document,
            ];
        }

        return $documents;
    }

    /**
     * @param array<string, mixed> $document
     */
    private function generate(RouteScanner $scanner, array $document): bool
    {
        $endpoints = $scanner->scan($document['paths'] ?? ['*']);
        $outputPath = $this->option('output') ?? $document['output'];

        if ($endpoints === []) {
            $this->warn("No API Toolkit endpoints found. Nothing written to {$outputPath}");

            return true;
        }

        $this->info(sprintf('Found %d endpoint(s).', count($endpoints)));

        $builder = new DocumentBuilder(
            title: $document['title'],
            version: $document['version'] ?? '1.0.0',
            description: $document['description'] ?? '',
            servers: $document['servers'] ?? [],
            securitySchemes: $document['security_schemes'] ?? [],
            security: $document['security'] ?? [],
        );

        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        if ($this->option('pretty') || (bool) ($document['pretty'] ?? false)) {
            $flags |= JSON_PRETTY_PRINT;
        }

        if (file_put_contents($outputPath, json_encode($builder->build($endpoints), $flags)) === false) {
            $this->error("Failed to write to {$outputPath}");

            return false;
        }

        $this->info("OpenAPI spec written to {$outputPath}");

        foreach ($builder->unreadableRequests() as $method => $reason) {
            $this->warn("Could not read {$method}, so its fields are left out: {$reason}");
        }

        return true;
    }
}
