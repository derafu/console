<?php

declare(strict_types=1);

/**
 * Derafu: Console - Symfony Console integration for the Derafu Kernel.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsConsole\Fixture;

/**
 * A non-string enum accepted by Symfony's container parameter contract.
 */
enum ConsoleMode
{
    case Test;
}
