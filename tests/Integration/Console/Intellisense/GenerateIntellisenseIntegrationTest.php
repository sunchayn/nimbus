<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Console\Intellisense;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\Constraints\SeeInOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Sunchayn\Nimbus\Console\Intellisense\GenerateIntellisenseCommand;
use Sunchayn\Nimbus\Modules\Intellisense\Contracts\IntellisenseContract;
use Sunchayn\Nimbus\Tests\Integration\Console\Intellisense\Stubs\Providers\FakeProviderOne;
use Sunchayn\Nimbus\Tests\Integration\Console\Intellisense\Stubs\Providers\FakeProviderTwo;
use Sunchayn\Nimbus\Tests\Support\Concerns\UsesTemporaryBasePath;
use Sunchayn\Nimbus\Tests\TestCase;
use Symfony\Component\Console\Command\Command;

#[CoversClass(GenerateIntellisenseCommand::class)]
class GenerateIntellisenseIntegrationTest extends TestCase
{
    use UsesTemporaryBasePath;

    private string $workingDirectory;

    private string $generatedPath;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::now());

        $this->workingDirectory = (string) getcwd();

        $basePath = $this->useTemporaryBasePath();

        chdir($basePath);

        $this->generatedPath = $basePath.GenerateIntellisenseCommand::TARGET_BASE_PATH;

        $this->withoutMockingConsoleOutput();
    }

    protected function tearDown(): void
    {
        chdir($this->workingDirectory);

        parent::tearDown();
    }

    public function test_it_generates_intellisense_properly(): void
    {
        // Arrange

        $this->registerCommandWith([
            FakeProviderOne::class,
            FakeProviderTwo::class,
        ]);

        // Act

        $exitCode = $this->artisan('generate-intellisense');

        // Assert

        $output = Artisan::output();

        $this->assertSame(
            expected: Command::SUCCESS,
            actual: $exitCode,
        );

        $this->assertStringContainsString(
            needle: '|_| \_|_|_| |_| |_|',
            haystack: $output,
        );

        $this->assertStringContainsStringInOrder(
            needles: [
                '>> Generating TypeScript Intellisense...',
                '> Generating fake-provider-one.ts',
                '✓ Generated.',
                '> Generating fake-provider-two.ts',
                '✓ Generated.',
                '✓ All Intellisense generated successfully!',
            ],
            haystack: $output,
        );

        $this->assertSame(
            expected: $this->getExpectedContentForProviderOne(),
            actual: file_get_contents($this->generatedPath.'fake-provider-one.ts'),
        );

        $this->assertSame(
            expected: $this->getExpectedContentForProviderTwo(),
            actual: file_get_contents($this->generatedPath.'fake-provider-two.ts'),
        );
    }

    public function test_it_handles_intellisense_generation_failure(): void
    {
        // Arrange

        $failingIntellisenseDummy = new class implements IntellisenseContract
        {
            public function getTargetFileName(): string
            {
                return 'test.ts';
            }

            public function generate(): string
            {
                throw new RuntimeException('Generation failed');
            }
        };

        $this->registerCommandWith([
            $failingIntellisenseDummy::class,
        ]);

        // Act

        $exitCode = $this->artisan('generate-intellisense');

        // Assert

        $output = Artisan::output();

        $this->assertSame(
            expected: Command::FAILURE,
            actual: $exitCode,
        );

        $this->assertStringContainsStringInOrder(
            needles: [
                '>> Generating TypeScript Intellisense...',
                '> Generating test.ts',
                'Failed to generate:.',
                'Generation failed',
            ],
            haystack: $output,
        );

        $this->assertStringNotContainsString(
            needle: 'generated successfully',
            haystack: $output,
        );

        $this->assertFileDoesNotExist($this->generatedPath.'test.ts');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Artisan::registerCommand(new GenerateIntellisenseCommand);

        // Act

        $exitCode = $this->artisan('generate-intellisense');

        // Assert

        $this->assertSame(
            expected: Command::SUCCESS,
            actual: $exitCode,
        );
    }

    /*
     * Generators.
     */

    private function getExpectedContentForProviderOne(): string
    {
        $datetime = CarbonImmutable::now()->toIso8601String();

        return <<<EXPECTED
/*
 * This file is auto-generated.
 * Don't update it manually, otherwise, your changes will be lost.
 * To update the file run `php bin/intellisense`.
 *
 * Generated at: $datetime.
 */

type FakeProviderOne = string;

enum FakeOneValues {
    foo = 'bar',
    bar = 'baz',
}

EXPECTED;
    }

    private function getExpectedContentForProviderTwo(): string
    {
        $datetime = CarbonImmutable::now()->toIso8601String();

        return <<<EXPECTED
/*
 * This file is auto-generated.
 * Don't update it manually, otherwise, your changes will be lost.
 * To update the file run `php bin/intellisense`.
 *
 * Generated at: $datetime.
 */

enum FakeTwoValues {
    foo = 'bar',
    bar = 'baz',
}

type FakeProviderTwo = number;

EXPECTED;
    }

    /*
     * Asserts.
     */

    /**
     * @param  list<string>  $needles
     */
    private function assertStringContainsStringInOrder(array $needles, string $haystack): void
    {
        $this->assertThat(
            value: $needles,
            constraint: new SeeInOrder($haystack),
        );
    }

    /*
     * Helpers.
     */

    /**
     * @param  list<class-string<IntellisenseContract>>  $providers
     */
    private function registerCommandWith(array $providers): void
    {
        $command = new GenerateIntellisenseCommand;

        invade($command)->intellisenseProviders = $providers;

        Artisan::registerCommand($command);
    }
}
