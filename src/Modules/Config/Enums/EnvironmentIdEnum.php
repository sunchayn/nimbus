<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Config\Enums;

/**
 * Environment ids that Nimbus treats in a special way.
 */
enum EnvironmentIdEnum: string
{
    case Current = 'current';

    case Production = 'production';

    /**
     * Stands for every environment that the user adds in the browser, as the server does not know them.
     */
    case Custom = 'custom';
}
