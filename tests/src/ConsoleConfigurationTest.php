<?php

declare(strict_types=1);

/**
 * Derafu: Console - Symfony Console integration for the Derafu Kernel.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsConsole;

use Derafu\Console\ConsoleKernelTrait;
use Derafu\Console\DependencyInjection\CommandCompilerPass;
use Derafu\Console\Translation\ConsoleTranslationResourceProvider;
use Derafu\TestsConsole\Fixture\ConsoleMode;
use Derafu\TestsConsole\Fixture\ContainerConsoleKernel;
use Derafu\TestsConsole\Fixture\GreetCommand;
use Derafu\Translation\Exception\Logic\TranslatableInvalidArgumentException as InvalidArgumentException;
use Derafu\Translation\TranslatorFactory;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use UnitEnum;

#[CoversTrait(ConsoleKernelTrait::class)]
#[UsesClass(ConsoleTranslationResourceProvider::class)]
final class ConsoleConfigurationTest extends TestCase
{
    /** @return iterable<string, array{array<array-key, mixed>|bool|float|int|UnitEnum|null}> */
    public static function nonStringParameters(): iterable
    {
        yield 'null' => [null];
        yield 'boolean' => [false];
        yield 'integer' => [123];
        yield 'float' => [1.5];
        yield 'array' => [['name']];
        yield 'enum' => [ConsoleMode::Test];
    }

    /** @return iterable<string, array{string, array<array-key, mixed>|bool|float|int|UnitEnum|null}> */
    public static function invalidStringParameters(): iterable
    {
        foreach (['kernel.app_name', 'kernel.app_version'] as $name) {
            foreach (self::nonStringParameters() as $type => [$value]) {
                yield "$name/$type" => [$name, $value];
            }
        }
    }

    /** @param array<array-key, mixed>|bool|float|int|UnitEnum|null $value */
    #[Test]
    #[DataProvider('invalidStringParameters')]
    public function rejectsConfiguredNamesAndVersionsThatAreNotStrings(
        string $name,
        array|bool|float|int|UnitEnum|null $value
    ): void {
        $container = new ContainerBuilder();
        $container->setParameter(CommandCompilerPass::PARAMETER, []);
        $container->setParameter($name, $value);

        try {
            (new ContainerConsoleKernel($container))->run(new ArrayInput(['--version' => true]), new BufferedOutput());
            $this->fail('An invalid console parameter must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $type = get_debug_type($value);
            $this->assertSame("The console parameter $name must be a string; $type given.", $exception->getMessage());
            $translator = TranslatorFactory::create('es', resourceProviders: [new ConsoleTranslationResourceProvider()]);
            $this->assertSame("El parámetro de consola $name debe ser un string; se recibió $type.", $exception->trans($translator));
        }
    }

    /** @return iterable<string, array{bool|float|int|string|UnitEnum|null}> */
    public static function invalidCommandCollections(): iterable
    {
        yield 'null' => [null];
        yield 'boolean' => [false];
        yield 'integer' => [123];
        yield 'float' => [1.5];
        yield 'string' => ['app.command.greet'];
        yield 'enum' => [ConsoleMode::Test];
    }

    #[Test]
    #[DataProvider('invalidCommandCollections')]
    public function rejectsACommandCollectionThatIsNotAnArray(bool|float|int|string|UnitEnum|null $value): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(CommandCompilerPass::PARAMETER, $value);

        try {
            (new ContainerConsoleKernel($container))->run(new ArrayInput(['command' => 'list']), new BufferedOutput());
            $this->fail('An invalid command collection must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $type = get_debug_type($value);
            $this->assertSame("The console command IDs parameter must be an array; $type given.", $exception->getMessage());
            $translator = TranslatorFactory::create('es', resourceProviders: [new ConsoleTranslationResourceProvider()]);
            $this->assertSame("El parámetro de identificadores de comandos de consola debe ser un arreglo; se recibió $type.", $exception->trans($translator));
        }
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidCommandIds(): iterable
    {
        yield from self::nonStringParameters();
        yield 'object' => [new stdClass()];
    }

    #[Test]
    #[DataProvider('invalidCommandIds')]
    public function rejectsNonStringCommandIds(mixed $id): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(CommandCompilerPass::PARAMETER, [$id]);

        try {
            (new ContainerConsoleKernel($container))->run(new ArrayInput(['command' => 'list']), new BufferedOutput());
            $this->fail('An invalid command ID must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $type = get_debug_type($id);
            $this->assertSame("Each console command ID must be a string; $type given.", $exception->getMessage());
            $translator = TranslatorFactory::create('es', resourceProviders: [new ConsoleTranslationResourceProvider()]);
            $this->assertSame("Cada identificador de comando de consola debe ser un string; se recibió $type.", $exception->trans($translator));
        }
    }

    #[Test]
    public function rejectsATaggedServiceThatIsNotACommand(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(CommandCompilerPass::PARAMETER, ['invalid.command']);
        $container->set('invalid.command', new stdClass());

        try {
            (new ContainerConsoleKernel($container))->run(new ArrayInput(['command' => 'list']), new BufferedOutput());
            $this->fail('A service that is not a command must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('The console service invalid.command must be a Command; stdClass given.', $exception->getMessage());
            $translator = TranslatorFactory::create('es', resourceProviders: [new ConsoleTranslationResourceProvider()]);
            $this->assertSame('El servicio de consola invalid.command debe ser un Command; se recibió stdClass.', $exception->trans($translator));
        }
    }

    #[Test]
    public function acceptsStringParametersAndAssociativeCommandIdArraysWithoutCoercion(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(CommandCompilerPass::PARAMETER, ['greeting' => 'app.command.greet']);
        $container->setParameter('kernel.app_name', 'Console fixture');
        $container->setParameter('kernel.app_version', '0');
        $container->set('app.command.greet', new GreetCommand());
        $kernel = new ContainerConsoleKernel($container);
        $output = new BufferedOutput();

        $this->assertSame(0, $kernel->run(new ArrayInput(['--version' => true]), $output));
        $this->assertSame('Console fixture 0' . PHP_EOL, $output->fetch());
        $this->assertSame(0, $kernel->run(new ArrayInput(['command' => 'app:greet']), $output));
        $this->assertStringContainsString('Hello, Derafu Console!', $output->fetch());
    }
}
