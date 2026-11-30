<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Magic\Actions;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Magic\Actions\ReadLookupValuesAction;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ReadLookupValuesAction::class)]
class ReadLookupValuesActionFunctionalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('email');
        });

        DB::table('users')->insert(
            collect(range(1, 25))->map(fn (int $id): array => ['email' => "u{$id}@test.dev"])->all(),
        );
    }

    public function test_it_reads_a_capped_list_with_the_highest_values_first(): void
    {
        // Arrange

        $action = resolve(ReadLookupValuesAction::class);

        // Act

        $values = $action->execute(
            allowed: [['table' => 'users', 'column' => 'id']],
            requested: [['table' => 'users', 'column' => 'id']],
        );

        // Assert

        $this->assertCount(
            expectedCount: ReadLookupValuesAction::MAX_ROWS,
            haystack: $values['users.id'],
        );

        $this->assertSame(
            expected: 25,
            actual: $values['users.id'][0],
        );
    }

    public function test_it_refuses_a_pair_that_is_not_allowed(): void
    {
        // Arrange

        $action = resolve(ReadLookupValuesAction::class);

        // Act

        $values = $action->execute(
            allowed: [['table' => 'users', 'column' => 'id']],
            requested: [
                ['table' => 'users', 'column' => 'email'],
                ['table' => 'orders', 'column' => 'id'],
            ],
        );

        // Assert

        $this->assertSame(
            expected: [],
            actual: $values,
        );
    }

    public function test_it_returns_an_empty_list_for_a_missing_table(): void
    {
        // Arrange

        $action = resolve(ReadLookupValuesAction::class);

        // Act

        $values = $action->execute(
            allowed: [['table' => 'ghosts', 'column' => 'id']],
            requested: [['table' => 'ghosts', 'column' => 'id']],
        );

        // Assert

        $this->assertSame(
            expected: ['ghosts.id' => []],
            actual: $values,
        );
    }

    public function test_it_refuses_unsafe_identifiers(): void
    {
        // Arrange

        $action = resolve(ReadLookupValuesAction::class);

        // Act

        $values = $action->execute(
            allowed: [['table' => 'users; drop', 'column' => 'id']],
            requested: [['table' => 'users; drop', 'column' => 'id']],
        );

        // Assert

        $this->assertSame(
            expected: [],
            actual: $values,
        );
    }
}
