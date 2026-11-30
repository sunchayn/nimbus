<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Toolbox;

use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Http\Api\Toolbox\Controllers\ToolboxController;
use Sunchayn\Nimbus\Modules\Magic\Toolbox\Actions\EncryptValueAction;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ToolboxController::class)]
class EncryptIntegrationTest extends TestCase
{
    public function test_it_returns_the_result_of_the_action(): void
    {
        // Arrange

        $encryptValueActionMock = $this->mock(EncryptValueAction::class);

        // Anticipate

        $encryptValueActionMock->shouldReceive('execute')->andReturn('::encrypted::');

        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.encrypt'), ['value' => 'dark', 'cookie_name' => 'theme']);

        // Assert

        $response->assertOk()->assertExactJson(['value' => '::encrypted::']);

        $encryptValueActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $value, ?string $cookieName): bool {
                $this->assertSame(
                    expected: 'dark',
                    actual: $value,
                );

                $this->assertSame(
                    expected: 'theme',
                    actual: $cookieName,
                );

                return true;
            });
    }

    public function test_it_requires_a_value(): void
    {
        // Arrange

        $encryptValueActionSpy = $this->spy(EncryptValueAction::class);

        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.encrypt'));

        // Assert

        $response->assertUnprocessable()->assertJsonValidationErrors('value');

        $encryptValueActionSpy->shouldNotHaveReceived('execute');
    }

    public function test_it_integrates(): void
    {
        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.encrypt'), ['value' => 'dark']);

        // Assert

        $response->assertOk();

        $this->assertSame(
            expected: 'dark',
            actual: Crypt::decryptString($response->json('value')),
        );
    }
}
