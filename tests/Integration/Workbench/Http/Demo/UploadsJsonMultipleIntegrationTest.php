<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Workbench\Http\Demo;

use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Tests\TestCase;
use Workbench\App\Http\Controllers\Demo\UploadsController;

#[CoversClass(UploadsController::class)]
class UploadsJsonMultipleIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    public function test_it_accepts_multiple_base64_files_including_data_uris(): void
    {
        // Act

        $response = $this->postJson(route('demo.uploads.json.multiple'), [
            'title' => 'Photos',
            'files' => [
                ['name' => 'a.txt', 'content' => base64_encode('a')],
                ['name' => 'b.png', 'content' => 'data:image/png;base64,'.base64_encode('bb')],
            ],
        ]);

        // Assert

        $response->assertCreated();

        $response->assertJsonPath('files.0.mime_type', 'application/octet-stream');
        $response->assertJsonPath('files.1.mime_type', 'image/png');
        $response->assertJsonPath('files.1.size', 2);
    }

    public function test_it_rejects_base64_content_over_the_size_limit(): void
    {
        // Act

        $response = $this->postJson(
            route('demo.uploads.json.multiple'),
            [
                'title' => 'Report',
                'files' => [
                    ['name' => 'big.bin', 'content' => base64_encode(str_repeat('a', 2 * 1024 * 1024 + 1))],
                ],
            ],
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files.0.content');
    }
}
