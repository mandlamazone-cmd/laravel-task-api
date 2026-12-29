<?php

namespace App\Support;

use Dedoc\Scramble\Support\Generator\MediaType;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;

/**
 * Adds the "code" field, which ApiErrorFormatter puts on every error, to the generated OpenAPI document.
 */
class DocumentErrorCodes
{
    public function __invoke(OpenApi $openApi): void
    {
        $inline = collect($openApi->paths)
            ->flatMap(fn ($path) => array_values($path->operations))
            ->flatMap(fn ($operation) => array_values($operation->responses ?? []))
            ->filter(fn ($response) => $response instanceof Response && (int) $response->code >= 400);

        $inline->concat($openApi->components->responses)->each($this->addCode(...));
    }

    private function addCode(mixed $response): void
    {
        $content = $response instanceof Response ? ($response->content['application/json'] ?? null) : null;
        $schema = $content instanceof MediaType ? $content->schema : $content;

        if ($schema instanceof Schema && $schema->type instanceof ObjectType) {
            $schema->type
                ->addProperty('code', (new StringType)->setDescription('A stable code for programs, for example not_found or validation_failed.'))
                ->addRequired(['code']);
        }
    }
}
