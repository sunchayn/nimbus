<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Config\Exceptions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Config\Exceptions\MisconfiguredValueException;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Contracts\SpecialAuthenticationInjectorContract;

#[CoversClass(MisconfiguredValueException::class)]
class MisconfiguredValueExceptionUnitTest extends TestCase
{
    public function test_because_special_authentication_injector_is_invalid(): void
    {
        // Act

        $exception = MisconfiguredValueException::becauseSpecialAuthenticationInjectorIsInvalid();

        // Assert

        $this->assertEquals(
            expected: 'The config value for `nimbus.auth.special.injector` MUST be a class string of type <'.SpecialAuthenticationInjectorContract::class.'>',
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::SPECIAL_AUTHENTICATION_INJECTOR,
            actual: $exception->getCode(),
        );
    }

    public function test_because_of_missing_dependency(): void
    {
        // Arrange

        $dependency = 'some/package';

        // Act

        $exception = MisconfiguredValueException::becauseOfMissingDependency($dependency);

        // Assert

        $this->assertEquals(
            expected: 'The config value for `nimbus.auth.special.injector` is an injector that requires the following dependency <some/package>',
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::MISSING_DEPENDENCIES,
            actual: $exception->getCode(),
        );
    }

    public function test_because_environment_is_invalid(): void
    {
        // Act

        $exception = MisconfiguredValueException::becauseEnvironmentIsInvalid('staging');

        // Assert

        $this->assertEquals(
            expected: 'The environment `staging` needs a name and an absolute http or https `base_url`.',
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::INVALID_ENVIRONMENT,
            actual: $exception->getCode(),
        );
    }

    public function test_because_of_invalid_guard_injector_combination(): void
    {
        // Arrange

        $suggestion = 'Try using another guard.';

        // Act

        $exception = MisconfiguredValueException::becauseOfInvalidGuardInjectorCombination($suggestion);

        // Assert

        $this->assertEquals(
            expected: "The config value for `nimbus.auth.guard` doesn't work with the selected injector. Try using another guard.",
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::INVALID_GUARD_INJECTOR_COMBINATION,
            actual: $exception->getCode(),
        );
    }

    public function test_because_default_application_is_invalid(): void
    {
        // Arrange

        $key = 'missing-app';

        // Act

        $exception = MisconfiguredValueException::becauseDefaultApplicationIsInvalid($key);

        // Assert

        $this->assertEquals(
            expected: "The default application `missing-app` doesn't have a matching configuration.",
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::INVALID_DEFAULT_APPLICATION,
            actual: $exception->getCode(),
        );
    }

    public function test_because_applications_are_not_defined(): void
    {
        // Act

        $exception = MisconfiguredValueException::becauseApplicationsAreNotDefined();

        // Assert

        $this->assertEquals(
            expected: 'There are no applications defined.',
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::INVALID_APPLICATIONS,
            actual: $exception->getCode(),
        );
    }

    public function test_because_route_processing_strategy_is_invalid_with_scalar(): void
    {
        // Act

        $exception = MisconfiguredValueException::becauseRouteProcessingStrategyIsInvalid('invalid_strategy');

        // Assert

        $this->assertEquals(
            expected: 'The configured route processing strategy `invalid_strategy` is invalid.',
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::INVALID_ROUTE_PROCESSING_STRATEGY,
            actual: $exception->getCode(),
        );
    }

    public function test_because_route_processing_strategy_is_invalid_with_non_scalar(): void
    {
        // Act

        $exception = MisconfiguredValueException::becauseRouteProcessingStrategyIsInvalid(['invalid']);

        // Assert

        $this->assertEquals(
            expected: 'The configured route processing strategy `array` is invalid.',
            actual: $exception->getMessage(),
        );

        $this->assertEquals(
            expected: MisconfiguredValueException::INVALID_ROUTE_PROCESSING_STRATEGY,
            actual: $exception->getCode(),
        );
    }
}
