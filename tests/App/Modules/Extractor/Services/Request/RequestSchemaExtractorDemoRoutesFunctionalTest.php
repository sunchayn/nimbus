<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Extractor\Services\Request;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Extractor\Services\Request\RequestSchemaExtractor;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(RequestSchemaExtractor::class)]
class RequestSchemaExtractorDemoRoutesFunctionalTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../../workbench/routes/demo.php');
    }

    public function test_it_marks_the_single_file_content_as_base64(): void
    {
        // Act

        $properties = $this->extractRequestSchema('demo/uploads/json/single')['properties']['file']['properties'];

        // Assert

        $this->assertSame(
            expected: 'base64',
            actual: $properties['content']['contentEncoding'],
        );

        $this->assertArrayNotHasKey(
            key: 'contentEncoding',
            array: $properties['name'],
        );

        $this->assertArrayNotHasKey(
            key: 'contentEncoding',
            array: $properties['mime_type'],
        );
    }

    public function test_it_marks_the_content_of_every_file_as_base64(): void
    {
        // Act

        $properties = $this->extractRequestSchema('demo/uploads/json/multiple')['properties']['files']['items']['properties'];

        // Assert

        $this->assertSame(
            expected: 'base64',
            actual: $properties['content']['contentEncoding'],
        );

        $this->assertArrayNotHasKey(
            key: 'contentEncoding',
            array: $properties['name'],
        );

        $this->assertArrayNotHasKey(
            key: 'contentEncoding',
            array: $properties['mime_type'],
        );
    }

    public function test_it_keeps_the_size_rules_of_the_files_array(): void
    {
        // Act

        $files = $this->extractRequestSchema('demo/uploads/json/multiple')['properties']['files'];

        // Assert

        $this->assertSame(
            expected: 1,
            actual: $files['minItems'],
        );

        $this->assertSame(
            expected: 3,
            actual: $files['maxItems'],
        );
    }

    public function test_it_extracts_the_rule_coverage_demo_request(): void
    {
        // Act

        $schema = $this->extractRequestSchema('demo/shapes/rule-coverage');

        // Assert

        $properties = $schema['properties'];

        $this->assertSame(
            expected: ['role', 'name', 'birthday', 'starts_at', 'slug', 'pin', 'password', 'password_confirmation', 'tags', 'author_id', 'email'],
            actual: $schema['required'],
        );

        $this->assertSame(
            expected: ['string', 'null'],
            actual: $properties['nickname']['type'],
        );

        $this->assertSame(
            expected: 'required if role is admin',
            actual: $properties['company']['description'],
        );

        $this->assertSame(
            expected: 'uri',
            actual: $properties['website']['format'],
        );

        $this->assertSame(
            expected: 'ipv4',
            actual: $properties['server_ip']['format'],
        );

        $this->assertSame(
            expected: 'date',
            actual: $properties['birthday']['format'],
        );

        $this->assertArrayNotHasKey(
            key: 'format',
            array: $properties['starts_at'],
        );

        $this->assertSame(
            expected: 'Y-m-d H:i',
            actual: $properties['starts_at']['dateFormat'],
        );

        $this->assertSame(
            expected: '^[a-z0-9-]+$',
            actual: $properties['slug']['pattern'],
        );

        $this->assertSame(
            expected: '^\d{4}$',
            actual: $properties['pin']['pattern'],
        );

        $this->assertTrue($properties['internal_note']['skipAutofill']);
        $this->assertTrue($properties['tags']['uniqueItems']);

        $this->assertSame(
            expected: ['table' => 'users', 'column' => 'id'],
            actual: $properties['author_id']['lookup'],
        );

        $this->assertArrayNotHasKey(
            key: 'lookup',
            array: $properties['email'],
        );

        $this->assertSame(
            expected: 'binary',
            actual: $properties['avatar']['format'],
        );
    }

    public function test_it_extracts_rule_objects_and_form_request_hooks(): void
    {
        // Act

        $schema = $this->extractRequestSchema('demo/shapes/rule-objects');

        // Assert

        $properties = $schema['properties'];

        $this->assertSame(
            expected: 'Post title',
            actual: $properties['title']['title'],
        );

        $this->assertNotContains(
            needle: 'slug',
            haystack: $schema['required'],
        );

        $this->assertSame(
            expected: ['admin', 'member'],
            actual: $properties['role']['enum'],
        );

        $this->assertContains(
            needle: 'company',
            haystack: $schema['required'],
        );

        $this->assertTrue($properties['discount']['skipAutofill']);

        $this->assertContains(
            needle: 'phone',
            haystack: $schema['required'],
        );

        $this->assertSame(
            expected: ['table' => 'users', 'column' => 'id'],
            actual: $properties['author_id']['lookup'],
        );

        $this->assertArrayNotHasKey(
            key: 'lookup',
            array: $properties['email'],
        );

        $this->assertSame(
            expected: 'binary',
            actual: $properties['banner']['format'],
        );

        $this->assertStringContainsString(
            needle: 'custom closure rule',
            haystack: $properties['code']['description'],
        );

        $this->assertStringContainsString(
            needle: 'authorize',
            haystack: $schema['description'],
        );
    }

    public function test_it_adds_the_query_keys_a_get_controller_reads(): void
    {
        // Act

        $schema = $this->extractRequestSchema('demo/query-parameters');

        // Assert

        $properties = $schema['properties'];

        $this->assertEqualsCanonicalizing(
            expected: ['per_page', 'search', 'featured', 'status', 'author'],
            actual: array_keys($properties),
        );

        $this->assertSame(
            expected: 'integer',
            actual: $properties['per_page']['type'],
        );

        $this->assertSame(
            expected: 'string',
            actual: $properties['search']['type'],
        );

        $this->assertSame(
            expected: [],
            actual: $schema['required'],
        );
    }

    /*
     * Helpers.
     */

    /**
     * @return array<string, mixed>
     */
    private function extractRequestSchema(string $uri): array
    {
        $route = collect(resolve('router')->getRoutes()->getRoutes())
            ->first(fn (Route $route): bool => $route->uri() === $uri);

        return resolve(RequestSchemaExtractor::class)
            ->extract($route)
            ->toJsonSchema();
    }
}
