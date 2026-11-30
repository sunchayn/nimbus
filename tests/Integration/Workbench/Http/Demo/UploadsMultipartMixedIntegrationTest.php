<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Workbench\Http\Demo;

use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Http\Controllers\Demo\UploadsController;

#[CoversClass(UploadsController::class)]
class UploadsMultipartMixedIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    public function test_it_accepts_mixed_multipart_fields(): void
    {
        // Act

        $response = $this->postJson(route('demo.uploads.multipart.mixed'), [
            'title' => 'Mixed',
            'meta' => ['description' => 'Nested text'],
            'file' => UploadedFile::fake()->createWithContent('main.txt', 'main'),
            'attachments' => [UploadedFile::fake()->createWithContent('extra.txt', 'extra')],
        ]);

        // Assert

        $response->assertCreated();

        $response->assertJsonPath('description', 'Nested text');
        $response->assertJsonPath('file.name', 'main.txt');
        $response->assertJsonPath('attachments.0.name', 'extra.txt');
    }
}
