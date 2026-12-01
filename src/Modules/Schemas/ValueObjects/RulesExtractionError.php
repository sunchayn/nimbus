<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Schemas\ValueObjects;

use Illuminate\Support\Str;
use Throwable;

class RulesExtractionError
{
    // Nimbus writes the tags. The values that come from host code are escaped.
    // The HTML is rendered once because a throwable cannot be serialized into a routes snapshot.
    private readonly string $html;

    public function __construct(Throwable $throwable)
    {
        $errorMessage = e(filled($throwable->getMessage())
            ? $throwable->getMessage()
            : '[no error message]');

        $file = e($throwable->getFile());

        $trace = Str::replace("\n", '<br >', e($throwable->getTraceAsString()));

        $this->html = <<<ERROR_HTML
<b>{$errorMessage}</b><br />
<small>{$file}::{$throwable->getLine()}</small>
<p class="text-xs">{$trace}</p>
ERROR_HTML;
    }

    public function toHtml(): string
    {
        return $this->html;
    }
}
