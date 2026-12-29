<?php

namespace Tests\Feature;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenApiDocumentTest extends TestCase
{
    use RefreshDatabase; // Scramble reads the column types from the database.

    public function test_the_committed_document_matches_the_code(): void
    {
        config(['app.url' => 'http://localhost:8000']);

        $this->assertSame(
            json_decode(file_get_contents(base_path('docs/openapi.json')), true),
            json_decode(json_encode(app(Generator::class)(Scramble::getGeneratorConfig('default'))), true),
            'The API changed. Run "php artisan scramble:export" and commit docs/openapi.json.',
        );
    }
}
