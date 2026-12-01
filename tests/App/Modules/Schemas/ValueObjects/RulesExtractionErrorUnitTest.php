<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Schemas\ValueObjects;

use Exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\RulesExtractionError;

#[CoversClass(RulesExtractionError::class)]
class RulesExtractionErrorUnitTest extends TestCase
{
    public function test_it_formats_exception_message_and_trace_to_html(): void
    {
        // Arrange

        $exception = new Exception('Validation failed during AST parsing');
        $error = new RulesExtractionError($exception);

        // Act

        $html = $error->toHtml();

        // Assert

        $this->assertStringContainsString('<b>Validation failed during AST parsing</b>', $html);
        $this->assertStringContainsString('<small>'.__FILE__, $html);
        $this->assertStringContainsString('<p class="text-xs">', $html);
    }

    public function test_it_uses_fallback_text_when_exception_message_is_empty(): void
    {
        // Arrange

        $exception = new Exception('');
        $error = new RulesExtractionError($exception);

        // Act

        $html = $error->toHtml();

        // Assert

        $this->assertStringContainsString('<b>[no error message]</b>', $html);
    }

    public function test_it_escapes_the_exception_values_and_keeps_its_own_tags(): void
    {
        // Arrange

        $exception = new Exception('<img src=x onerror=alert(1)>boom');
        $error = new RulesExtractionError($exception);

        // Act

        $html = $error->toHtml();

        // Assert

        $this->assertStringContainsString('<b>&lt;img src=x onerror=alert(1)&gt;boom</b><br />', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('<p class="text-xs">', $html);
        $this->assertStringContainsString('<br >', $html);
    }

    public function test_it_escapes_the_value_only_once(): void
    {
        // Arrange

        $error = new RulesExtractionError(new Exception('a & b'));

        // Act

        $html = $error->toHtml();

        // Assert

        $this->assertStringContainsString('<b>a &amp; b</b>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }
}
