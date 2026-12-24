<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Check;
use EugeneErg\Assert\Rule;
use EugeneErg\AssertSymfony\AssertBundle;
use EugeneErg\AssertSymfony\Profiler\Caller;
use EugeneErg\AssertSymfony\Profiler\Checks;
use EugeneErg\AssertSymfony\Profiler\ChecksCollector;
use EugeneErg\AssertSymfony\Profiler\Line;
use EugeneErg\AssertSymfony\Profiler\Names;
use EugeneErg\AssertSymfony\Profiler\ProfilerPass;
use EugeneErg\AssertSymfony\Profiler\Row;
use EugeneErg\AssertSymfony\Tests\Fixtures\App\Kernel;
use EugeneErg\AssertSymfony\Tests\Fixtures\App\Notes;
use EugeneErg\AssertSymfony\Tests\Fixtures\Order;
use Exception;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Profiler\Profiler;

/**
 * @internal
 */
#[CoversClass(AssertBundle::class)]
#[CoversClass(Caller::class)]
#[CoversClass(Checks::class)]
#[CoversClass(ChecksCollector::class)]
#[CoversClass(Line::class)]
#[CoversClass(Names::class)]
#[CoversClass(ProfilerPass::class)]
#[CoversClass(Row::class)]
#[UsesNamespace('EugeneErg\AssertSymfony')]
final class ProfilerTest extends TestCase
{
    private ?Kernel $kernel = null;

    #[Override]
    protected function tearDown(): void
    {
        if ($this->kernel !== null) {
            $this->kernel->shutdown();
            // FrameworkBundle sets it when it boots
            restore_exception_handler();
        }

        Assert::observe(null);
    }

    /**
     * @throws IOException
     */
    #[Override]
    public static function tearDownAfterClass(): void
    {
        (new Filesystem())->remove(\dirname((new Kernel(true))->getCacheDir()));
    }

    /**
     * @throws Exception
     */
    public function testThePanel(): void
    {
        $kernel = $this->kernel(true);
        $panel = self::text(self::panel($kernel, self::handle($kernel, '/save/nope')));

        self::assertMatchesRegularExpression(
            '~Checks of Assert 1 Checks 1 Failed \d+\.\d\d ms Total time Rule Called at Checks Failed Time, ms email SaveController\.php / at line \d+ 1 1 \d+\.\d\d email Violation Code value must be an email address email " nope "~',
            $panel,
        );
    }

    /**
     * @throws Exception
     */
    public function testAnArgumentOfAController(): void
    {
        $kernel = $this->kernel(true);
        $response = self::handle($kernel, '/orders/0');
        $panel = self::text(self::panel($kernel, $response));

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('ShowOrder Symfony 1 1 ', $panel);
        self::assertStringContainsString('id must be greater than 0 greaterThan', $panel);
    }

    /**
     * Each request has its own checks, and one with none has no part in the toolbar.
     *
     * @throws Exception
     */
    public function testEachRequestHasItsOwn(): void
    {
        $kernel = $this->kernel(true);
        $saved = self::handle($kernel, '/save/a@b.co');
        $idle = self::handle($kernel, '/idle');

        self::assertStringContainsString('Checks of Assert 1 Checks 0 Failed', self::text(self::panel($kernel, $saved)));
        self::assertStringContainsString('Checks of Assert 1 Failed 0 Time', self::text(self::toolbar($kernel, $saved)));
        self::assertStringContainsString('Nothing was checked by Assert.', self::text(self::panel($kernel, $idle)));
        self::assertStringNotContainsString('Checks of Assert', self::toolbar($kernel, $idle));
    }

    /**
     * @throws Exception
     */
    public function testWithoutAProfilerNobodyWatches(): void
    {
        $kernel = $this->kernel(false);

        self::assertSame('<html><body>saved</body></html>', self::handle($kernel, '/save/a@b.co')->getContent());
        self::assertFalse($kernel->getContainer()->has(Checks::class));
        self::assertNull(Assert::observe(null));
    }

    public function testABundleOfNoContainer(): void
    {
        $bundle = new AssertBundle();
        $bundle->setContainer(null);
        $bundle->boot();
        self::assertNull(Assert::observe(null));
        $bundle->shutdown();
    }

    public function testTheServicesOfThePanel(): void
    {
        $container = new ContainerBuilder();
        (new ProfilerPass())->process($container);
        self::assertFalse($container->has(Checks::class));

        $container->register('profiler', Profiler::class);
        (new ProfilerPass())->process($container);

        self::assertSame(
            ['%kernel.project_dir%', ['%kernel.project_dir%/vendor', '%kernel.cache_dir%', '%kernel.build_dir%']],
            $container->getDefinition(Caller::class)->getArguments(),
        );
        self::assertSame(['kernel.reset' => [['method' => 'reset']]], $container->getDefinition(Checks::class)->getTags());
        self::assertSame(
            ['data_collector' => [['id' => 'assert', 'template' => '@Assert/profiler.html.twig', 'priority' => 310]]],
            $container->getDefinition(ChecksCollector::class)->getTags(),
        );
    }

    /**
     * FrameworkBundle takes the collectors by a pass of priority 0.
     */
    public function testThePanelIsAddedBeforeTheProfilerIsMade(): void
    {
        $container = new ContainerBuilder();
        $before = self::createStub(CompilerPassInterface::class);
        $after = self::createStub(CompilerPassInterface::class);
        $container->addCompilerPass($before, priority: 10);
        (new AssertBundle())->build($container);
        $container->addCompilerPass($after, priority: 10);
        $passes = array_values(array_filter(
            $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
            static fn(CompilerPassInterface $pass): bool => \in_array($pass, [$before, $after], true) || $pass instanceof ProfilerPass,
        ));

        self::assertEquals([$before, new ProfilerPass(), $after], $passes);
    }

    /**
     * @throws Exception
     */
    public function testAnObserverOfTheApplicationGoesOn(): void
    {
        $notes = new Notes();
        Assert::observe($notes);
        $kernel = $this->kernel(true);
        self::handle($kernel, '/save/nope');

        self::assertSame(['nope'], $notes->data);
        $kernel->shutdown();
        self::assertSame($notes, Assert::observe($notes));

        // a second time there is nothing to give back
        $other = new Notes();
        Assert::observe($other);
        $bundle = $kernel->getBundle('AssertBundle');
        $bundle->shutdown();
        self::assertSame($other, Assert::observe(null));
    }

    /**
     * @throws Exception
     */
    public function testTheCollector(): void
    {
        $checks = new Checks(new Caller(__DIR__, [__DIR__ . '/Fixtures']));
        $collector = new ChecksCollector($checks);
        self::assertSame(['assert', [], 0, 0, 0.0], [$collector->getName(), $collector->getRows(), $collector->getChecks(), $collector->getFailed(), $collector->getMilliseconds()]);

        $email = Assert::email(Assert::value());
        $failed = new Check($email, 'nope', $email->violations('nope'), 0.5);

        $line = 0;

        foreach ([$failed, new Check($email, 'a@b.co', [], 0.25), new Check(Assert::isInt(Assert::value()), 1, [], 2)] as $check) {
            $line = __LINE__ + 1;
            $checks->checked($check);
        }

        $collector->collect(new Request(), new Response());
        self::assertSame([], $collector->getRows());
        $collector->lateCollect();
        $rows = $collector->getRows();
        self::assertCount(1, $rows[0]['failures'] ?? []);
        self::assertSame('nope', $rows[0]['failures'][0]['data']->getValue());
        self::assertSame([['message' => 'value must be an email address', 'code' => 'email']], $rows[0]['failures'][0]['violations']);
        unset($rows[0]['failures']);
        self::assertSame([
            ['name' => 'email', 'file' => __FILE__, 'line' => $line, 'checks' => 2, 'failed' => 1, 'milliseconds' => 0.75],
            ['name' => 'type', 'file' => __FILE__, 'line' => $line, 'checks' => 1, 'failed' => 0, 'milliseconds' => 2.0, 'failures' => []],
        ], $rows);
        self::assertSame([3, 1, 2.75], [$collector->getChecks(), $collector->getFailed(), $collector->getMilliseconds()]);

        $collector->reset();
        self::assertSame([[], []], [$collector->getRows(), $checks->rows()]);
    }

    public function testChecksAtTwoLinesAreTwoRows(): void
    {
        $checks = new Checks(new Caller(__DIR__, []));
        $check = new Check(Assert::isInt(Assert::value()), 1, [], 1);
        $checks->checked($check);
        $checks->checked($check);

        self::assertSame([1, 1], array_column($checks->rows(), 'checks'));
    }

    public function testTheFirstFailuresAreKept(): void
    {
        $rule = Assert::isInt(Assert::value());
        $row = new Row('type', null);

        for ($value = 0; $value < 12; ++$value) {
            $row->add(new Check($rule, "x{$value}", $rule->violations("x{$value}"), 1));
        }

        self::assertSame([12, 12, 12.0], [$row->checks, $row->failed, $row->milliseconds]);
        self::assertSame(['x0', 'x1', 'x2', 'x3', 'x4', 'x5', 'x6', 'x7', 'x8', 'x9'], array_column($row->failures, 'data'));
    }

    /**
     * @param list<array{file?: string, line?: int}> $trace
     */
    #[DataProvider('provideCallersCases')]
    public function testCallers(array $trace, ?Line $line): void
    {
        self::assertEquals($line, (new Caller('/app', ['/app/vendor', '/app/var/cache/']))->find($trace));
    }

    /**
     * @return iterable<string, array{list<array{file?: string, line?: int}>, null|Line}>
     */
    public static function provideCallersCases(): iterable
    {
        $index = ['file' => '/app/public/index.php', 'line' => 5];
        $vendor = ['file' => '/app/vendor/eugene-erg/assert/src/Rule.php', 'line' => 1];

        yield 'the nearest' => [[$vendor, ['file' => '/app/src/A.php', 'line' => 2], ['file' => '/app/src/B.php', 'line' => 3], $index], new Line('/app/src/A.php', 2)];

        yield 'code made in the cache' => [[['file' => '/app/var/cache/dev/A.php', 'line' => 2], ['file' => '/app/src/B.php', 'line' => 3], $index], new Line('/app/src/B.php', 3)];

        yield 'called by PHP itself' => [[[], ['file' => '/app/src/B.php', 'line' => 3], $index], new Line('/app/src/B.php', 3)];

        yield 'a directory of a like name' => [[['file' => '/app2/A.php', 'line' => 2], ['file' => '/app/vendors/B.php', 'line' => 3], $index], new Line('/app/vendors/B.php', 3)];

        yield 'only the front controller' => [[$vendor, $index], null];
    }

    #[DataProvider('provideNamesCases')]
    public function testNames(Rule $rule, string $name): void
    {
        self::assertSame($name, Names::of($rule));
    }

    /**
     * @return iterable<string, array{Rule, string}>
     */
    public static function provideNamesCases(): iterable
    {
        $value = Assert::value();

        yield 'a class' => [Assert::attributes(Order::class), Order::class];

        yield 'a rule' => [Assert::uuid($value), 'uuid'];

        yield 'compiled' => [Assert::compile(Assert::uuid($value)), 'uuid'];

        yield 'all' => [Assert::all(Assert::isString($value), Assert::not(Assert::email($value))), 'all(type, not(email))'];

        yield 'any' => [Assert::any(Assert::uuid($value), Assert::email($value)), 'any(uuid, email)'];

        yield 'each' => [Assert::each($value, Assert::uuid($value)), 'each(uuid)'];

        yield 'some' => [Assert::some($value, Assert::uuid($value)), 'some(uuid)'];

        yield 'another' => [Assert::known($value, static fn(array $values): array => $values), 'known'];
    }

    private function kernel(bool $profiler): Kernel
    {
        $this->kernel = new Kernel($profiler);
        $this->kernel->boot();

        return $this->kernel;
    }

    /**
     * @throws Exception
     */
    private static function handle(Kernel $kernel, string $path): Response
    {
        $request = Request::create($path);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    /**
     * @throws Exception
     */
    private static function panel(Kernel $kernel, Response $response): string
    {
        return (string) self::handle($kernel, "/_profiler/{$response->headers->get('X-Debug-Token')}?panel=assert")->getContent();
    }

    /**
     * @throws Exception
     */
    private static function toolbar(Kernel $kernel, Response $response): string
    {
        return (string) self::handle($kernel, "/_wdt/{$response->headers->get('X-Debug-Token')}")->getContent();
    }

    /**
     * What is read on the page from the words "Checks of Assert".
     */
    private static function text(string $page): string
    {
        $text = html_entity_decode((string) preg_replace(['~<(script|style)\b.*?</\1>~s', '~<[^>]+>~'], ' ', $page));
        $text = (string) preg_replace('~\s+~', ' ', $text);

        return (string) strstr($text, 'Checks of Assert');
    }
}
