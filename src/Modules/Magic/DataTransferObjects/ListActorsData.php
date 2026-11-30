<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Magic\DataTransferObjects;

class ListActorsData
{
    public function __construct(
        public readonly string $guard,
        public readonly string $search = '',
    ) {}
}
