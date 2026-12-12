<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Violation;
use EugeneErg\AssertSymfony\Matches;
use EugeneErg\AssertSymfony\MatchesValidator;
use EugeneErg\AssertSymfony\Paths;
use EugeneErg\AssertSymfony\Tests\Fixtures\Broken;
use EugeneErg\AssertSymfony\Tests\Fixtures\Line;
use EugeneErg\AssertSymfony\Tests\Fixtures\Order;
use EugeneErg\AssertSymfony\Tests\Fixtures\Signup;
use EugeneErg\AssertSymfony\Violations;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Throwable;

/**
 * Rules of Assert as constraints of Symfony, and their violations as its own.
 *
 * @internal
 */
#[CoversClass(Matches::class)]
#[CoversClass(MatchesValidator::class)]
#[CoversClass(Paths::class)]
#[CoversClass(Violations::class)]
final class SymfonyTest extends TestCase
{
    public function testAClassByTheAttributesOfAssert(): void
    {
        $violations = self::validator()->validate(new Order('no', [new Line('a', 1), ['sku' => 'B', 'qty' => 0]]));

        self::assertSame([
            ['email', 'email must be an email address', 'email'],
            ['lines[0].sku', 'lines[0].sku must match "/^[A-Z]+$/"', 'matchesRegularExpression'],
            ['lines[1][qty]', 'lines[1].qty must be greater than 0', 'greaterThan'],
        ], self::rows($violations));
        self::assertInstanceOf(Violation::class, $violations->get(0)->getCause());
    }

    public function testAPropertyByAMethodThatMakesItsRule(): void
    {
        self::assertSame([['email', 'email must be an email address', 'email']], self::rows(self::validator()->validate(new Signup('no'))));
        self::assertSame([], self::rows(self::validator()->validate(new Signup('ann@example.com'))));
        self::assertSame(
            [['profile[name]', 'profile.name must be of type string, int given', 'type']],
            self::rows(self::validator()->validate(new Signup('ann@example.com', ['name' => 1]))),
        );
    }

    public function testARuleInCode(): void
    {
        $violations = self::validator()->validate(['a' => ['b' => 1]], new Matches(Assert::key('a')->each(Assert::isString(Assert::value()))));

        self::assertSame([['[a][b]', 'a.b must be of type string, int given', 'type']], self::rows($violations));
    }

    public function testAFieldOfAForm(): void
    {
        $form = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(self::validator()))
            ->getFormFactory()
            ->createBuilder(FormType::class)
            ->add('email', TextType::class, ['constraints' => [new Matches(Assert::that(Assert::value())->email())]])
            ->getForm()
        ;

        $form->submit(['email' => 'no']);

        self::assertFalse($form->isValid());
        self::assertSame("ERROR: email must be an email address\n", (string) $form->get('email')->getErrors());
    }

    /**
     * @param class-string<Throwable> $exception
     */
    #[DataProvider('provideMistakesCases')]
    public function testMistakes(mixed $value, Constraint $constraint, string $exception): void
    {
        $this->expectException($exception);

        // the mistake is found before the validator needs its context
        (new MatchesValidator())->validate($value, $constraint);
    }

    /**
     * @return iterable<string, array{mixed, Constraint, class-string<Throwable>}>
     */
    public static function provideMistakesCases(): iterable
    {
        yield 'a class constraint on no object' => [5, new Matches(), UnexpectedValueException::class];

        yield 'another constraint' => [5, new NotNull(), UnexpectedTypeException::class];
    }

    public function testAMethodThatMakesNoRule(): void
    {
        $this->expectExceptionObject(new LogicException('EugeneErg\AssertSymfony\Tests\Fixtures\Rules::nothing() makes no rule.'));

        self::validator()->validate(new Broken());
    }

    public function testTargets(): void
    {
        self::assertSame([Constraint::CLASS_CONSTRAINT, Constraint::PROPERTY_CONSTRAINT], (new Matches())->getTargets());
    }

    public function testTheExceptionOfSymfony(): void
    {
        $data = ['email' => 'no', 'lines' => [new Line('A', 0)]];

        try {
            Assert::hydrate(Order::class, $data, Violations::exception($data));
            self::fail('No exception');
        } catch (ValidationFailedException $exception) {
            self::assertSame($data, $exception->getValue());
            self::assertSame([
                ['[email]', 'email must be an email address', 'email'],
                ['[lines][0].qty', 'lines[0].qty must be greater than 0', 'greaterThan'],
            ], self::rows($exception->getViolations()));
            $first = $exception->getViolations()->get(0);
            self::assertSame($data, $first->getRoot());
            self::assertSame('no', $first->getInvalidValue());
            self::assertSame('{subject} must be an email address', $first->getMessageTemplate());
            self::assertSame(['subject' => 'email', 'value' => 'email'], $first->getParameters());
        }
    }

    public function testAListOfViolations(): void
    {
        $list = Violations::list([new Violation('type', ['a', 0], 'a[0] must be of type int')], ['a' => ['x']]);

        self::assertSame([['[a][0]', 'a[0] must be of type int', 'type']], self::rows($list));
        self::assertSame(['a' => ['x']], $list->get(0)->getRoot());
    }

    public function testPathsInObjectsWithoutAProperty(): void
    {
        // past a missing property, nothing tells an object: brackets
        self::assertSame('a[b]', Paths::of(new stdClass(), ['a', 'b']));
        self::assertSame('[a][b]', Paths::of(null, ['a', 'b']));
    }

    /**
     * @return list<array{string, string, ?string}>
     */
    private static function rows(ConstraintViolationListInterface $violations): array
    {
        $rows = [];

        foreach ($violations as $violation) {
            $rows[] = [$violation->getPropertyPath(), (string) $violation->getMessage(), $violation->getCode()];
        }

        return $rows;
    }

    private static function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }
}
