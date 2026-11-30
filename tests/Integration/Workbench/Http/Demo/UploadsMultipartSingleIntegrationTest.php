<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Workbench\Http\Demo;

use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Http\Controllers\Demo\UploadsController;

#[CoversClass(UploadsController::class)]
class UploadsMultipartSingleIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    public function test_it_accepts_a_single_multipart_file(): void
    {
        // Act

        $response = $this->postJson(route('demo.uploads.multipart.single'), [
            'title' => 'Report',
            'file' => UploadedFile::fake()->createWithContent('report.txt', 'hello'),
        ]);

        // Assert

        $response->assertCreated();

        $response->assertJsonPath('title', 'Report');
        $response->assertJsonPath('file.name', 'report.txt');
        $response->assertJsonPath('file.size', 5);
        $response->assertJsonPath('file.sha256', hash('sha256', 'hello'));
    }

    public function test_it_rejects_a_multipart_request_without_a_file(): void
    {
        // Act

        $response = $this->postJson(
            route('demo.uploads.multipart.single'),
            ['title' => 'Report'],
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }
}
