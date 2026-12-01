<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Extractor\Services\Request\Strategies\Stubs;

use Illuminate\Http\Request;

/**
 * Stub controller whose inline validate() rules cannot be read from the code.
 */
class InlineRulesFormsControllerStub
{
    public function unreadableWithQuery(Request $request): void
    {
        $request->query('page');

        $request->validate(array_merge(config('rules'), ['b' => 'string']));
    }
}
