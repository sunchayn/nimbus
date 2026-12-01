<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Extractor\Services\Request\Strategies;

use Generator;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Modules\Extractor\Services\Request\Strategies\InlineRequestValidatorStrategy;
use Sunchayn\Nimbus\Modules\Schemas\ValueObjects\Schema;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(InlineRequestValidatorStrategy::class)]
class InlineRequestValidatorStrategyRulesFormsFunctionalTest extends TestCase
{
    private const HINT = 'Some validation rules could not be read from the code, so they are missing here';

    /**
     * @var list<string>
     */
    private array $controllerFiles = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->controllerFiles);

        parent::tearDown();
    }

    #[DataProvider('readableFormsProvider')]
    public function test_it_reads_the_rules_of_a_form(
        string $controllerBody,
        array $expectedProperties,
        array $expectedRequired,
    ): void {
        // Act

        $schema = $this->extract($controllerBody);

        // Assert

        $json = $schema->toJsonSchema();

        $this->assertSame($expectedProperties, array_keys($json['properties']));

        $this->assertSame($expectedRequired, $json['required']);

        $this->assertArrayNotHasKey('description', $json);
    }

    public static function readableFormsProvider(): Generator
    {
        yield 'plain variable' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $rules = ['a' => 'required|integer', 'b' => 'string'];

                $request->validate($rules);
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'array union' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $rules = ['a' => 'required|integer'];

                $request->validate($rules + ['b' => 'string']);
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'array_merge' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $rules = ['a' => 'required|integer'];

                $request->validate(array_merge($rules, ['b' => 'string']));
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'array spread' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $rules = ['a' => 'required|integer'];

                $request->validate([...$rules, 'b' => 'string']);
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'dimension assignment' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $rules = ['a' => 'required|integer'];

                $rules['b'] = 'string';

                $request->validate($rules);
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'self constant' => [
            'controllerBody' => <<<'PHP'
            public const RULE = 'required|integer';

            public function handle(Request $request): void
            {
                $request->validate(['a' => self::RULE, 'b' => 'string']);
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'static constant' => [
            'controllerBody' => <<<'PHP'
            public const RULES = ['required', 'integer'];

            public function handle(Request $request): void
            {
                $request->validate(['a' => static::RULES, 'b' => 'string']);
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'class name constant' => [
            'controllerBody' => <<<'PHP'
            public const RULE = 'required|integer';

            public function handle(Request $request): void
            {
                $request->validate(['a' => {{class}}::RULE, 'b' => 'string']);
            }
            PHP,
            'expectedProperties' => [
                'a',
                'b',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];

        yield 'constant in a variable' => [
            'controllerBody' => <<<'PHP'
            public const RULE = 'required|integer';

            public function handle(Request $request): void
            {
                $rules = ['a' => self::RULE];

                $request->validate($rules);
            }
            PHP,
            'expectedProperties' => [
                'a',
            ],
            'expectedRequired' => [
                'a',
            ],
        ];
    }

    public function test_it_reads_the_type_of_a_rule_held_in_a_constant(): void
    {
        // Act

        $json = $this->extract(<<<'PHP'
            public const RULE = 'required|integer';

            public function handle(Request $request): void
            {
                $request->validate(['a' => self::RULE, 'b' => 'string']);
            }
            PHP)->toJsonSchema();

        // Assert

        $this->assertSame('integer', $json['properties']['a']['type']);

        $this->assertSame('string', $json['properties']['b']['type']);
    }

    public function test_it_reads_implode_inside_a_rule(): void
    {
        // Act

        $json = $this->extract(<<<'PHP'
            public function handle(Request $request): void
            {
                $request->validate(['a' => ['required', 'in:'.implode(',', ['x', 'y'])]]);
            }
            PHP)->toJsonSchema();

        // Assert

        $this->assertSame(['x', 'y'], $json['properties']['a']['enum']);
    }

    public function test_it_never_produces_an_enum_with_a_null_value(): void
    {
        // Act

        $json = $this->extract(<<<'PHP'
            public function handle(Request $request): void
            {
                $request->validate(['a' => ['required', 'in:'.implode(',', [$request->input('x')])]]);
            }
            PHP)->toJsonSchema();

        // Assert

        $this->assertArrayNotHasKey('enum', $json['properties']['a']);
    }

    #[DataProvider('unreadableFormsProvider')]
    public function test_it_returns_no_fields_and_a_hint_when_the_rules_cannot_be_read(string $controllerBody): void
    {
        // Act

        $schema = $this->extract($controllerBody);

        // Assert

        $this->assertTrue($schema->isEmpty());

        $this->assertSame([self::HINT], $schema->hints);

        $this->assertSame(self::HINT, $schema->toJsonSchema()['description']);
    }

    public static function unreadableFormsProvider(): Generator
    {
        yield 'union with an unknown side' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $request->validate($request->all() + ['b' => 'string']);
            }
            PHP,
        ];

        yield 'spread of an unknown value' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $request->validate([...$request->all(), 'b' => 'string']);
            }
            PHP,
        ];

        yield 'merge with an unknown call' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $request->validate(array_merge(config('rules'), ['b' => 'string']));
            }
            PHP,
        ];

        yield 'dimension assignment on an unknown variable' => [
            'controllerBody' => <<<'PHP'
            public function handle(Request $request): void
            {
                $rules = config('rules');

                $rules['b'] = 'string';

                $request->validate($rules);
            }
            PHP,
        ];
    }

    public function test_it_keeps_the_readable_call_and_adds_a_hint_for_the_other(): void
    {
        // Act

        $schema = $this->extract(<<<'PHP'
            public function handle(Request $request): void
            {
                $request->validate(['a' => 'required']);

                $request->validate(array_merge(config('rules'), ['b' => 'string']));
            }
            PHP);

        // Assert

        $this->assertSame(['a'], array_keys($schema->toJsonSchema()['properties']));

        $this->assertSame([self::HINT], $schema->hints);
    }

    /**
     * Builds a controller class from the given body and reads the rules of its handle method.
     * The placeholder {{class}} in the body stands for the name of the generated class.
     */
    private function extract(string $controllerBody): Schema
    {
        $className = 'InlineRulesFormsController'.bin2hex(random_bytes(4));

        $file = (string) tempnam(sys_get_temp_dir(), 'nimbus_rules_');

        $this->controllerFiles[] = $file;

        $body = str_replace('{{class}}', $className, $controllerBody);

        file_put_contents(
            filename: $file,
            data: "<?php\n\nuse Illuminate\\Http\\Request;\n\nclass {$className}\n{\n{$body}\n}\n",
        );

        require $file;

        $route = $this->createMock(Route::class);

        $route->method('getControllerClass')->willReturn($className);

        $route->method('getActionMethod')->willReturn('handle');

        $schema = $this->app->make(InlineRequestValidatorStrategy::class)->attempt($route);

        $this->assertInstanceOf(Schema::class, $schema);

        return $schema;
    }
}
