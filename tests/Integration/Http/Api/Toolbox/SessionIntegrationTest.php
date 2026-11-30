<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Toolbox;

use Illuminate\Support\Facades\Session;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Http\Api\Toolbox\Controllers\ToolboxController;
use Sunchayn\Nimbus\Modules\Magic\Toolbox\Actions\ReadSessionAction;
use Sunchayn\Nimbus\Modules\Magic\Toolbox\Exceptions\InvalidToolInputException;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ToolboxController::class)]
class SessionIntegrationTest extends TestCase
{
    public function test_it_returns_the_result_of_the_action(): void
    {
        // Arrange

        $readSessionActionMock = $this->mock(ReadSessionAction::class);

        // Anticipate

        $readSessionActionMock->shouldReceive('execute')->andReturn(['user' => 'jane']);

        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.session'), ['value' => '::cookie::']);

        // Assert

        $response->assertOk()->assertExactJson(['session' => ['user' => 'jane']]);

        $readSessionActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $cookieValue): bool {
                $this->assertSame(
                    expected: '::cookie::',
                    actual: $cookieValue,
                );

                return true;
            });
    }

    public function test_it_requires_a_value(): void
    {
        // Arrange

        $readSessionActionSpy = $this->spy(ReadSessionAction::class);

        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.session'));

        // Assert

        $response->assertUnprocessable()->assertJsonValidationErrors('value');

        $readSessionActionSpy->shouldNotHaveReceived('execute');
    }

    public function test_it_reports_an_unknown_session(): void
    {
        // Arrange

        $readSessionActionMock = $this->mock(ReadSessionAction::class);

        // Anticipate

        $readSessionActionMock->shouldReceive('execute')->andThrow(InvalidToolInputException::becauseSessionIsUnknown());

        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.session'), ['value' => '::cookie::']);

        // Assert

        $response->assertUnprocessable()->assertExactJson(['message' => 'No stored session matches this value.']);
    }

    public function test_it_integrates(): void
    {
        // Arrange

        config()->set('session.driver', 'array');

        $store = Session::driver();
        $store->setId(str_repeat('a', 40));
        $store->put('user', 'jane');
        $store->save();

        // Act

        $response = $this->postJson(route('nimbus.api.toolbox.session'), ['value' => str_repeat('a', 40)]);

        // Assert

        $response->assertOk()->assertJsonPath('session.user', 'jane');
    }
}
