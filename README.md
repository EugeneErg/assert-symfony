# eugene-erg/assert-symfony

Rules of [eugene-erg/assert](https://github.com/EugeneErg/Assert) in Symfony: a constraint of its validator, for its forms too, and violations as its own, at property paths (`lines[1].qty`), with the code of Assert and the violation itself as their cause.

```bash
composer require eugene-erg/assert-symfony
```

## A class by the attributes of Assert

```php
use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertSymfony\Matches;

#[Matches]
final readonly class Order
{
    public function __construct(
        #[A\Email] public string $email,
        #[A\Each(Line::class)] public array $lines,
    ) {}
}

$validator->validate($order);   // email: email must be an email address; lines[1].qty: ...
```

It works wherever the validator does: `#[MapRequestPayload]`, Messenger, API Platform.

## A property by a rule

An attribute cannot hold a rule built in code; it names the static method that makes it:

```php
#[Matches([OrderRules::class, 'email'])]   // OrderRules::email(): Rule
public string $email;
```

## A field of a form

```php
$builder->add('email', EmailType::class, [
    'constraints' => [new Matches(Assert::that(Assert::value())->email())],
]);
```

The error shows at the field, named by it: "email must be an email address".

## In a controller or a service

```php
use EugeneErg\AssertSymfony\Violations;

$order = Assert::hydrate(Order::class, $data, Violations::exception($data));
```

A failure is `ValidationFailedException`, as Symfony's own validation throws; `Violations::list()` gives the list alone.

## Messages

The messages are those of Assert, in English; the translator of the validator gets them as they are. For other languages, translate the violations with [eugene-erg/assert-icu-i18n-translator](https://github.com/EugeneErg/assert-icu-i18n-translator).

## Development

```bash
composer check   # code style, PHPStan at max, tests, 100% of mutants killed
```
