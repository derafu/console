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

use Derafu\Console\Contract\ConsoleKernelInterface;
use Derafu\Console\Runtime;
use Derafu\Console\Translation\ConsoleTranslationResourceProvider;
use Derafu\Translation\Exception\Logic\TranslatableInvalidArgumentException as InvalidArgumentException;
use Derafu\Translation\TranslatorFactory;
use Derafu\Value\Exception\TypeMismatchException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(Runtime::class)]
#[UsesClass(ConsoleTranslationResourceProvider::class)]
final class RuntimeTest extends TestCase
{
    #[Test]
    public function fallsBackToProdAndDebugFalseWhenNothingIsSet(): void
    {
        unset($_SERVER['APP_ENV'], $_SERVER['APP_DEBUG'], $_ENV['APP_ENV'], $_ENV['APP_DEBUG']);

        $context = Runtime::getApplicationContext();

        $this->assertSame('prod', $context['APP_ENV']);
        $this->assertFalse($context['APP_DEBUG']);
    }

    #[Test]
    public function readsRealValuesFromServerEvenWhenEnvIsEmpty(): void
    {
        // Regression: $_ENV alone is not reliable across PHP installs (it
        // depends on the `variables_order` php.ini directive including
        // `E`). This asserts $_SERVER is honored on its own, since that is
        // what a real process environment variable lands in under the CLI
        // SAPI regardless of that setting.
        unset($_ENV['APP_ENV'], $_ENV['APP_DEBUG']);
        $_SERVER['APP_ENV'] = 'prod';
        $_SERVER['APP_DEBUG'] = false;

        $context = Runtime::getApplicationContext();

        $this->assertSame('prod', $context['APP_ENV']);
        $this->assertFalse($context['APP_DEBUG']);

        unset($_SERVER['APP_ENV'], $_SERVER['APP_DEBUG']);
    }

    #[Test]
    public function envTakesPrecedenceOverServerWhenBothAreSet(): void
    {
        $_SERVER['APP_ENV'] = 'prod';
        $_ENV['APP_ENV'] = 'test';

        $context = Runtime::getApplicationContext();

        $this->assertSame('test', $context['APP_ENV']);

        unset($_SERVER['APP_ENV'], $_ENV['APP_ENV']);
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function rejectsNumericKeysInTheApplicationContext(bool $fromEnvironment): void
    {
        if ($fromEnvironment) {
            $_ENV[-1] = 'invalid context entry';
        } else {
            $_SERVER[-1] = 'invalid context entry';
        }

        try {
            $this->expectException(TypeMismatchException::class);
            $this->expectExceptionMessage('The value at "-1" of console application context must be of type string key, int given.');

            Runtime::getApplicationContext();
        } finally {
            if ($fromEnvironment) {
                unset($_ENV[-1]);
            } else {
                unset($_SERVER[-1]);
            }
        }
    }

    #[Test]
    public function preservesContextValuesWithoutConvertingTheirTypes(): void
    {
        $_SERVER['CONSOLE_CONTEXT_VALUE'] = 'server value';
        $_ENV['CONSOLE_CONTEXT_VALUE'] = ['enabled' => false, 'count' => 0, 'label' => '0012'];
        $_ENV['APP_ENV'] = null;
        $_SERVER['APP_ENV'] = 'test';
        $_ENV['APP_DEBUG'] = null;
        $_SERVER['APP_DEBUG'] = true;

        try {
            $context = Runtime::getApplicationContext();

            $this->assertSame($_ENV['CONSOLE_CONTEXT_VALUE'], $context['CONSOLE_CONTEXT_VALUE']);
            $this->assertSame('prod', $context['APP_ENV']);
            $this->assertFalse($context['APP_DEBUG']);
        } finally {
            unset($_SERVER['CONSOLE_CONTEXT_VALUE'], $_ENV['CONSOLE_CONTEXT_VALUE']);
            unset($_SERVER['APP_ENV'], $_ENV['APP_ENV'], $_SERVER['APP_DEBUG'], $_ENV['APP_DEBUG']);
        }
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidFactoryResults(): iterable
    {
        yield 'null' => [null];
        yield 'string' => ['kernel'];
        yield 'integer' => [1];
        yield 'array' => [[]];
        yield 'object without run' => [new stdClass()];
    }

    #[Test]
    #[DataProvider('invalidFactoryResults')]
    public function rejectsFactoryResultsThatDoNotImplementTheConsoleContract(mixed $value): void
    {
        $script = <<<'PHP'
require $argv[1];
$value = json_decode($argv[2]);
try {
    Derafu\Console\Runtime::run(static fn (array $context) => $value);
    echo 'accepted';
} catch (Derafu\Translation\Exception\Logic\TranslatableInvalidArgumentException $exception) {
    $translator = Derafu\Translation\TranslatorFactory::create(
        'es',
        resourceProviders: [new Derafu\Console\Translation\ConsoleTranslationResourceProvider()],
    );
    echo json_encode([
        'message' => $exception->getMessage(),
        'translation' => $exception->trans($translator),
    ], JSON_THROW_ON_ERROR);
}
PHP;
        $process = proc_open([
            PHP_BINARY,
            '-r',
            $script,
            dirname(__DIR__, 2) . '/vendor/autoload.php',
            json_encode($value, JSON_THROW_ON_ERROR),
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process));
        $this->assertSame('', $stderr);
        $this->assertIsString($stdout);
        $response = json_decode($stdout, true);
        $this->assertIsArray($response);
        $this->assertSame(
            'The console application factory must return an instance of ' . ConsoleKernelInterface::class . '; ' . get_debug_type($value) . ' given.',
            $response['message'],
        );
        $this->assertSame(
            'La fábrica de la aplicación de consola debe devolver una instancia de ' . ConsoleKernelInterface::class . '; se recibió ' . get_debug_type($value) . '.',
            $response['translation'],
        );
    }

    #[Test]
    public function rejectsAnIncompatibleKernelFromADynamicallyResolvedFactory(): void
    {
        $container = new ContainerBuilder();
        $container->set('console.factory', static fn (array $context): stdClass => new stdClass());
        $factory = $container->get('console.factory');
        $this->assertIsCallable($factory);

        try {
            Runtime::run($factory);
            $this->fail('The factory result must implement the console kernel contract.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'The console application factory must return an instance of ' . ConsoleKernelInterface::class . '; stdClass given.',
                $exception->getMessage(),
            );
            $translator = TranslatorFactory::create('es', resourceProviders: [new ConsoleTranslationResourceProvider()]);
            $this->assertSame(
                'La fábrica de la aplicación de consola debe devolver una instancia de ' . ConsoleKernelInterface::class . '; se recibió stdClass.',
                $exception->trans($translator),
            );
        }
    }

    #[Test]
    public function runBuildsTheKernelFromTheResolvedContextAndReturnsItsExitCode(): void
    {
        $_SERVER['APP_ENV'] = 'test';
        $_SERVER['APP_DEBUG'] = true;

        $receivedContext = null;
        $kernel = new class () implements ConsoleKernelInterface {
            public function run(
                ?InputInterface $input = null,
                ?OutputInterface $output = null
            ): int {
                return 7;
            }
        };

        $exitCode = Runtime::run(function (array $context) use ($kernel, &$receivedContext) {
            $receivedContext = $context;

            return $kernel;
        });

        $this->assertSame(7, $exitCode);
        $this->assertIsArray($receivedContext);
        $this->assertArrayHasKey('APP_ENV', $receivedContext);
        $this->assertArrayHasKey('APP_DEBUG', $receivedContext);
        $this->assertSame('test', $receivedContext['APP_ENV']);
        $this->assertTrue($receivedContext['APP_DEBUG']);

        unset($_SERVER['APP_ENV'], $_SERVER['APP_DEBUG']);
    }
}
