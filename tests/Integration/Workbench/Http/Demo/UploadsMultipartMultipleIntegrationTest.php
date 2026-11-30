<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Workbench\Http\Demo;

use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Http\Controllers\Demo\UploadsController;

#[CoversClass(UploadsController::class)]
class UploadsMultipartMultipleIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    public function test_it_accepts_multiple_multipart_files(): void
    {
        // Act

        $response = $this->postJson(route('demo.uploads.multipart.multiple'), [
            'title' => 'Photos',
            'files' => [
                UploadedFile::fake()->createWithContent('a.txt', 'a'),
                UploadedFile::fake()->createWithContent('b.txt', 'bb'),
            ],
        ]);

        // Assert

        $response->assertCreated();

        $response->assertJsonCount(2, 'files');
        $response->assertJsonPath('files.0.name', 'a.txt');
        $response->assertJsonPath('files.1.size', 2);
    }
}
