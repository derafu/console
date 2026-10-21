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

use Derafu\Console\ConsoleKernelTrait;
use Derafu\Console\Contract\ConsoleKernelInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Runs the console trait against an explicitly configured real container.
 */
final class ContainerConsoleKernel implements ConsoleKernelInterface
{
    use ConsoleKernelTrait;

    public function __construct(private readonly ContainerInterface $container)
    {
    }

    protected function getContainer(): ContainerInterface
    {
        return $this->container;
    }
}
