<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Workbench\Http\Demo;

use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Http\Controllers\Demo\UploadsController;

#[CoversClass(UploadsController::class)]
class UploadsJsonSingleIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    public function test_it_accepts_a_single_base64_file(): void
    {
        // Act

        $response = $this->postJson(route('demo.uploads.json.single'), [
            'title' => 'Report',
            'file' => [
                'name' => 'report.txt',
                'content' => base64_encode('hello'),
                'mime_type' => 'text/plain',
            ],
        ]);

        // Assert

        $response->assertCreated();

        $response->assertJsonPath('file.name', 'report.txt');
        $response->assertJsonPath('file.size', 5);
        $response->assertJsonPath('file.mime_type', 'text/plain');
        $response->assertJsonPath('file.sha256', hash('sha256', 'hello'));
    }

    public function test_it_rejects_invalid_base64_content(): void
    {
        // Act

        $response = $this->postJson(
            route('demo.uploads.json.single'),
            [
                'title' => 'Report',
                'file' => ['name' => 'report.txt', 'content' => '%%% not base64 %%%'],
            ],
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file.content');
    }
}
