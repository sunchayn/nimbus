<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\Services\Authorization\Handlers;

use Closure;
use Generator;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Exceptions\InvalidAuthorizationValueException;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandlerFactory;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\BasicAuthAuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\BearerAuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\CurrentUserAuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\ImpersonateUserAuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\NoAuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\TokenForUserAuthorizationHandler;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(AuthorizationHandlerFactory::class)]
#[CoversMethod(BasicAuthAuthorizationHandler::class, 'fromArray')]
class AuthorizationHandlerFactoryFunctionalTest extends TestCase
{
    #[DataProvider('createAuthorizationHandlerDataProvider')]
    public function test_it_creates_handler(
        AuthorizationCredentials $authorizationCredentials,
        string $expectedAuthorizationHandler,
        Closure $checkIsValid,
    ): void {
        // Arrange

        $factory = resolve(AuthorizationHandlerFactory::class);

        // Act

        $actualAuthorizationHandler = $factory->create($authorizationCredentials);

        // Assert

        $this->assertInstanceOf(
            expected: $expectedAuthorizationHandler,
            actual: $actualAuthorizationHandler,
        );

        $this->assertTrue(
            $checkIsValid->call($this, $authorizationCredentials, $actualAuthorizationHandler),
        );
    }

    public static function createAuthorizationHandlerDataProvider(): Generator
    {
        yield 'None handler' => [
            'authorizationCredentials' => AuthorizationCredentials::none(),
            'expectedAuthorizationHandler' => NoAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, NoAuthorizationHandler $handler): bool => true,
        ];

        yield 'Bearer handler' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Bearer, value: 'foobar'),
            'expectedAuthorizationHandler' => BearerAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, BearerAuthorizationHandler $handler): bool => $handler->token === 'foobar',
        ];

        yield 'Basic handler' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Basic, value: ['username' => 'foo', 'password' => 'bar']),
            'expectedAuthorizationHandler' => BasicAuthAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, BasicAuthAuthorizationHandler $handler): bool => $handler->username === 'foo' && $handler->password === 'bar',
        ];

        yield 'Impersonate handler' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Impersonate, value: '22'),
            'expectedAuthorizationHandler' => ImpersonateUserAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, ImpersonateUserAuthorizationHandler $handler): bool => $handler->userId === 22,
        ];

        yield 'Impersonate handler with a ULID' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Impersonate, value: '01HZX3Y8K2M4N6P8Q0R2S4T6V8'),
            'expectedAuthorizationHandler' => ImpersonateUserAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, ImpersonateUserAuthorizationHandler $handler): bool => $handler->userId === '01HZX3Y8K2M4N6P8Q0R2S4T6V8',
        ];

        yield 'Impersonate handler with a guard' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Impersonate, value: '22', guard: 'web'),
            'expectedAuthorizationHandler' => ImpersonateUserAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, ImpersonateUserAuthorizationHandler $handler): bool => $handler->userId === 22,
        ];

        yield 'Token handler' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Token, value: '22', abilities: ['posts:read']),
            'expectedAuthorizationHandler' => TokenForUserAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, TokenForUserAuthorizationHandler $handler): bool => $handler->userId === 22 && $handler->abilities === ['posts:read'],
        ];

        yield 'Current User handler' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::CurrentUser, value: '22'),
            'expectedAuthorizationHandler' => CurrentUserAuthorizationHandler::class,
            'checkIsValid' => fn (AuthorizationCredentials $credentials, CurrentUserAuthorizationHandler $handler): bool => true,
        ];
    }

    #[DataProvider('authorizationHandlerValidationDataProvider')]
    public function test_it_validates_values_upon_creation(
        AuthorizationCredentials $authorizationCredentials,
        string $expectedError,
    ): void {
        // Arrange

        $factory = resolve(AuthorizationHandlerFactory::class);

        // Anticipate

        $this->expectException(InvalidAuthorizationValueException::class);
        $this->expectExceptionMessage($expectedError);

        // Act

        $factory->create($authorizationCredentials);
    }

    public static function authorizationHandlerValidationDataProvider(): Generator
    {
        yield 'Impersonate handler doesnt allow `nulls`' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Impersonate, value: null),
            'expectedError' => 'The user ID is required for this authorization type.',
        ];

        yield 'Impersonate handler doesnt allow empty strings' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Impersonate, value: ''),
            'expectedError' => 'The user ID is required for this authorization type.',
        ];

        yield 'Impersonate handler doesnt allow arrays`' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Impersonate, value: ['username' => 'foo', 'password' => 'bar']),
            'expectedError' => 'The user ID is required for this authorization type.',
        ];

        yield 'Token handler doesnt allow `nulls`' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Token, value: null),
            'expectedError' => 'The user ID is required for this authorization type.',
        ];

        yield 'Bearer handler doesnt allow `nulls`' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Bearer, value: null),
            'expectedError' => 'Bearer token value is not a string.',
        ];

        yield 'Bearer handler doesnt allow arrays' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Bearer, value: ['username' => 'foo', 'password' => 'bar']),
            'expectedError' => 'Bearer token value is not a string.',
        ];

        yield 'Basic handler doesnt allow `nulls`' => [
            'authorizationCredentials' => new AuthorizationCredentials(AuthorizationTypeEnum::Basic, value: null),
            'expectedError' => 'Basic Auth credentials are invalid.',
        ];

        yield 'Basic handler doesnt allow strings' => [
            'authorizationCredentials' => new AuthorizationCredentials(
                AuthorizationTypeEnum::Basic,
                value: Arr::random(['abc', '22']),
            ),
            'expectedError' => 'Basic Auth credentials are invalid.',
        ];
    }

    #[DataProvider('currentHostOnlyTypesProvider')]
    public function test_it_rejects_current_host_only_types_for_other_environments(AuthorizationTypeEnum $type): void
    {
        // Arrange

        $factory = resolve(AuthorizationHandlerFactory::class);

        // Anticipate

        $this->expectException(InvalidAuthorizationValueException::class);
        $this->expectExceptionCode(InvalidAuthorizationValueException::TYPE_IS_CURRENT_HOST_ONLY);

        // Act

        $factory->create(new AuthorizationCredentials(type: $type, value: '1'), isCurrentHost: false);
    }

    public static function currentHostOnlyTypesProvider(): Generator
    {
        yield 'current user' => [
            'type' => AuthorizationTypeEnum::CurrentUser,
        ];

        yield 'impersonate' => [
            'type' => AuthorizationTypeEnum::Impersonate,
        ];
    }
}
