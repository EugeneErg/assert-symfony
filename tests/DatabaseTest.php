<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use ReflectionException;
use ReflectionFunction;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Attributes\Constraint;
use EugeneErg\Assert\Attributes\Field;
use EugeneErg\Assert\Violation;
use EugeneErg\AssertSymfony\AssertBundle;
use EugeneErg\AssertSymfony\Attributes\Exists;
use EugeneErg\AssertSymfony\Attributes\Unique;
use EugeneErg\AssertSymfony\Database\Entities;
use EugeneErg\AssertSymfony\Tests\Fixtures\Database\CodeType;
use EugeneErg\AssertSymfony\Tests\Fixtures\Database\Page;
use EugeneErg\AssertSymfony\Tests\Fixtures\Database\PageForm;
use EugeneErg\AssertSymfony\Tests\Fixtures\Database\Queries;
use EugeneErg\AssertSymfony\Tests\Fixtures\Database\Site;
use EugeneErg\AssertSymfony\Tests\Fixtures\Database\Tag;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;

/**
 * Entities of Doctrine in a real database, SQLite in memory: what is asked of it, and how often.
 *
 * @internal
 */
#[CoversClass(Exists::class)]
#[CoversClass(Unique::class)]
#[CoversClass(Entities::class)]
#[CoversClass(AssertBundle::class)]
final class DatabaseTest extends TestCase
{
    private Queries $queries;

    private AssertBundle $bundle;

    #[Override]
    protected function setUp(): void
    {
        if (!Type::hasType('code')) {
            Type::addType('code', CodeType::class);
        }

        $this->queries = new Queries();
        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new AttributeDriver([]));
        $configuration->setProxyDir(sys_get_temp_dir());
        $configuration->setProxyNamespace('Proxies');
        $configuration->setMiddlewares([new Middleware($this->queries)]);

        if (\PHP_VERSION_ID >= 80400) {
            $configuration->enableNativeLazyObjects(true);
        }

        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration), $configuration);
        (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(Site::class), $manager->getClassMetadata(Page::class), $manager->getClassMetadata(Tag::class)]);
        $one = new Site(1);
        $two = new Site(2);

        foreach ([$one, $two, new Page(1, 'about', $one), new Page(2, 'home'), new Page(3, 'news', $two, false), new Tag('php', 'language')] as $entity) {
            $manager->persist($entity);
        }

        $manager->flush();
        $this->queries->count = 0;
        $managers = self::createStub(ManagerRegistry::class);
        $managers->method('getManagerForClass')->willReturnCallback(static fn(string $class): ?EntityManager => \in_array($class, [Page::class, Tag::class], true) ? $manager : null);
        $container = new Container();
        $container->set('doctrine', $managers);
        $this->bundle = new AssertBundle();
        $this->bundle->setContainer($container);
        $this->bundle->boot();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->bundle->shutdown();
    }

    /**
     * @param list<mixed>  $values
     * @param list<string> $messages
     */
    #[DataProvider('provideValuesCases')]
    public function testValues(Constraint $attribute, array $values, array $messages, int $queries): void
    {
        self::assertSame($messages, self::messages(Assert::each(Assert::value(), $attribute->rule(Assert::value()))->violations($values)));
        self::assertSame($queries, $this->queries->count);
    }

    /**
     * @return iterable<string, array{Constraint, list<mixed>, list<string>, int}>
     */
    public static function provideValuesCases(): iterable
    {
        yield 'exist' => [new Exists(Page::class), [1, '2', 1], [], 1];

        yield 'one does not' => [new Exists(Page::class), [1, 5], ['[1] must refer to an existing record'], 1];

        yield 'free' => [new Unique(Page::class, 'slug'), ['new', 'other'], [], 1];

        yield 'taken' => [new Unique(Page::class, 'slug'), ['new', 'home'], ['[1] must not be taken'], 1];

        yield 'taken in another case' => [new Unique(Page::class, 'slug'), ['new', 'HOME'], ['[1] must not be taken'], 3];

        yield 'an association' => [new Exists(Page::class, 'site'), [1, 3], ['[1] must refer to an existing record'], 1];

        yield 'an enum' => [new Exists(Page::class, 'kind'), ['page', 'post'], ['[1] must refer to an existing record'], 1];

        yield 'what the type of the field cannot take' => [new Exists(Page::class, 'made'), ['today'], ['[0] must refer to an existing record'], 1];

        yield 'one of the values the type cannot take' => [new Exists(Tag::class, 'code'), ['a-1', 'php'], ['[0] must refer to an existing record'], 1];

        yield 'fields beside it' => [new Exists(Page::class, with: ['live' => true, 'site' => null]), [1, 2, 3], ['[0] must refer to an existing record', '[2] must refer to an existing record'], 1];

        yield 'in another case, with null beside it' => [new Exists(Page::class, 'slug', ['site' => null]), ['HOME'], [], 2];

        yield 'in another case, with a value beside it' => [new Exists(Page::class, 'slug', ['site' => 2]), ['NEWS'], [], 2];
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $messages
     */
    #[DataProvider('provideAClassCases')]
    public function testAClass(array $data, array $messages, int $queries): void
    {
        self::assertSame($messages, self::messages(Assert::attributes(PageForm::class)->violations($data)));
        self::assertSame($queries, $this->queries->count);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>, int}>
     */
    public static function provideAClassCases(): iterable
    {
        yield 'free on this site' => [['slug' => 'about', 'site' => 2], [], 1];

        yield 'taken on this site' => [['slug' => 'about', 'site' => 1], ['slug must not be taken'], 1];

        yield 'taken with none' => [['slug' => 'home'], ['slug must not be taken'], 1];

        yield 'the page being changed' => [['slug' => 'about', 'site' => 1, 'id' => 1], [], 1];

        yield 'the page being changed, in another case' => [['slug' => 'About', 'site' => 1, 'id' => 1], [], 2];

        yield 'another page being changed' => [['slug' => 'About', 'site' => 1, 'id' => 2], ['slug must not be taken'], 2];

        yield 'a list' => [['slug' => 'new', 'related' => [1, 3, 4]], ['related[1] must refer to an existing record', 'related[2] must refer to an existing record'], 2];

        yield 'data that fail' => [['slug' => 'much too long', 'related' => [4]], ['length of slug must be less than or equal to 10'], 0];
    }

    /**
     * "about" of site 1 is found, and is not that of no site.
     */
    public function testARowOfNoItem(): void
    {
        $rule = Assert::each(Assert::value(), (new Exists(Page::class, 'slug', ['site' => new Field('site')]))->rule(Assert::ref('slug')));

        self::assertSame(
            ['[0].slug must refer to an existing record', '[1].slug must refer to an existing record'],
            self::messages($rule->violations([['slug' => 'ABOUT', 'site' => null], ['slug' => 'home', 'site' => 1]])),
        );
    }

    /**
     * An identifier no entity can have leaves none out: the name is taken all the same.
     */
    public function testNoIdentifier(): void
    {
        $rule = (new Unique(Tag::class, 'name', new Field('code')))->rule(Assert::ref('name'));

        self::assertSame(['name must not be taken'], self::messages($rule->violations(['name' => 'LANGUAGE', 'code' => 'a-1'])));
        self::assertSame([], $rule->violations(['name' => 'LANGUAGE', 'code' => 'php']));
    }

    public function testNoField(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Page::class . ' has no field "title".');

        (new Exists(Page::class, 'title'))->rule(Assert::value())->validate(1);
    }

    public function testNoEntity(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('#[Exists] and #[Unique] ask Doctrine about entities: ' . PageForm::class . ' is none, or AssertBundle is not on.');

        (new Exists(PageForm::class))->rule(Assert::value())->validate(1);
    }

    #[DataProvider('provideNoDoctrineCases')]
    public function testNoDoctrine(?Container $container): void
    {
        $this->bundle->shutdown();

        if ($container !== null) {
            $this->bundle->setContainer($container);
            $this->bundle->boot();
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('AssertBundle is not on.');

        (new Exists(Page::class))->rule(Assert::value())->validate(1);
    }

    /**
     * @return iterable<string, array{?Container}>
     */
    public static function provideNoDoctrineCases(): iterable
    {
        yield 'the kernel is shut down' => [null];

        yield 'an application without it' => [new Container()];
    }

    public function testTheContainerIsGone(): void
    {
        $this->bundle->setContainer(null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('AssertBundle is not on.');

        (new Exists(Page::class))->rule(Assert::value())->validate(1);
    }

    /**
     * @param list<Violation> $violations
     *
     * @return list<string>
     */
    private static function messages(array $violations): array
    {
        return array_map(static fn(Violation $violation): string => $violation->message, $violations);
    }

    /**
     * A plain parameter, of a constructor or of a method that reads a value, has rules too.
     *
     * @throws ReflectionException
     */
    public function testTheAttributesOnAParameter(): void
    {
        $function = new ReflectionFunction(static fn(#[Exists(Page::class)] int $page, #[Unique(Page::class, 'slug')] string $slug): bool => true);

        foreach ($function->getParameters() as $parameter) {
            foreach ($parameter->getAttributes() as $attribute) {
                self::assertInstanceOf(Constraint::class, $attribute->newInstance());
            }
        }
    }
}
