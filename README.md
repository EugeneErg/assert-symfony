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

## The database

Two attributes ask Doctrine what the data cannot tell, wherever the class is checked: in the validator, a form, a controller, `Assert::hydrate()`. They need `AssertBundle`.

```php
use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertSymfony\Attributes\{Exists, Unique};

final readonly class SavePage
{
    public function __construct(
        #[Unique(Page::class, 'slug', except: new A\Field('id'), with: ['site' => new A\Field('siteId')])]
        public string $slug,
        #[Exists(Site::class)]                                          // its id
        public int $siteId,
        #[A\Each(new Exists(Tag::class, with: ['archived' => false]))]
        public array $tags = [],
        public ?int $id = null,                                         // the page being changed, or null
    ) {}
}
```

- **One query** for all the values of an attribute, however many lines the data has, and none when the rest of the data fails.
- The field of an entity, or an association for the identifier of what it holds. The filters of Doctrine apply.
- The database compares: where it does not tell `Ann@x.com` from `ann@x.com`, the address is taken. A value written otherwise than its row takes a query of its own.
- Of two requests at a time both may find a value free: keep the unique index too.

A question of your own, to another service or by a query of your own, is `Assert::known()`.

## Requests and responses

With [eugene-erg/assert-http](https://github.com/EugeneErg/assert-http) (`composer require eugene-erg/assert-http`), a class reads a request of Symfony from its path, its query, its headers, its cookies and its body, and writes a response; the same for an API you call with HttpClient:

```php
use EugeneErg\AssertSymfony\Http\{ClientRequestWriter, ClientResponseReader, RequestReader, ResponseWriter};

// a controller
$order = (new RequestReader())->read($request)->hydrate(ShowOrder::class);   // the parameters of the route are the path
return (new ResponseWriter())->write(Output::of($order), 201);

// an API you call
$response = (new ClientRequestWriter($httpClient))->write(Output::of($query), 'GET', 'https://api.test/orders/{id}');
$answer = (new ClientResponseReader())->read($response)->hydrate(OrderView::class);   // whatever the status
```

The readers take `Decoders` of your own formats, the writers an `Encoder`; `UploadedFiles::multipart()` sends an uploaded file by the name it came with. Installed, the package tells Assert that name too, so `#[A\Extension('jpg')]` checks it and not the temporary one.

## Controllers

With `AssertBundle` in `config/bundles.php`, a controller takes a class marked `#[FromRequest]` of eugene-erg/assert-http as an argument, read from the request and checked, and answers with a `Reply`:

```php
#[FromRequest]
final readonly class ShowOrder
{
    public function __construct(#[Path] #[A\Positive] public int $id, #[Query] public int $page = 1) {}
}

#[Route('/orders/{id}')]
public function show(ShowOrder $query): Reply
{
    return new Reply($this->orders->view($query), 200);   // written by the attributes of its class
}
```

A violation is answered with a 422, a body not in its format with a 400, both as a `Problem` of eugene-erg/assert-http in `application/problem+json` (RFC 9457): `errors` of `{in, pointer, code, detail}`, as `{"in": "path", "pointer": "/id", "code": "greaterThan", "detail": "path.id must be greater than 0"}`. The bundle writes only these, by its `ProblemException` (whose previous is the `ValidationFailedException` of the validator): other exceptions, `#[MapRequestPayload]` among them, are left as the application writes them.

A controller may also return the data itself: its return type is what it answers, and `#[Status]` of eugene-erg/assert-http (on the class of the data, or on the method) is the code, 200 by default, 204 for `void`:

```php
/** @throws OrderNotFound */
#[Route('/orders', methods: ['POST'])]
#[Status(201)]
public function create(NewOrder $order): OrderView
{
    return $this->orders->create($order);
}

#[Status(404)]
final class OrderNotFound extends FailureException {}   // thrown as new OrderNotFound('No order 7')
```

A `Failure` thrown (a `FailureException`, or any exception of the interface) is answered with its `Problem` in `application/problem+json`, the status by its `#[Status]`; the `@throws` of the controller put it in the document. A controller of a nullable class of its data (`?OrderView`) is a `LogicException`: null answers nothing, return `void` or declare `#[Responds]`. A `Response`, a `Reply` or `mixed` returned are Symfony's as before.

A controller declares what it answers with `#[Responds(OrderView::class, 201)]` of eugene-erg/assert-http, as many as it has; in debug (`kernel.debug`: dev and the tests) a `Reply` none of them declares is a `LogicException`, so the document of the route says what it answers. A closure controller declares the same way: `#[Responds(OrderView::class)] fn(ShowOrder $query) => new Reply(...)`. The bundle registers a `RequestReader` and a `ResponseWriter` as services: replace them to read your own formats or write another.

## The profiler

With `AssertBundle` and the profiler of Symfony on, the panel **Assert** shows every check of a request, whoever made it: the validator, an argument of a controller, `Assert::hydrate()` in a service.

- Each rule with the line of your code that called it, how many times, how many failed, and the time.
- The first ten failed checks of each: the violations with their codes, and the data. As with the forms of Symfony, what a user typed is kept in the profile, so keep the profiler out of production.
- The toolbar shows the number of failed checks, or of all when none has. A command run with `--profile` has the panel too.

The time of `#[Exists]` and `#[Unique]` includes their queries. A check by `Assert::compile($rule)->closure()` is not seen: it is the check with nothing around it. Where there is no profiler, nothing watches and nothing is slower.

## The routes for the document of OpenAPI

With eugene-erg/assert-open-api, `OpenApi\RouteDescriber` describes the routes whose controllers declare `#[Responds]` or return a class of their data (or `void`), for the bridge to make the operations of the document of:

```php
$described = (new RouteDescriber(firewalls: ['^/api' => 'bearer']))->describe($router->getRouteCollection());
$described->routes;     // list of RouteDescription
$described->warnings;   // a route of any method, a granted route no firewall takes
```

A route of optional variables at its end (`/blog/{page}` with a default) is one path each, `/blog/{page}` and `/blog`, of one name; an important variable (`{!page}`) is not optional. The patterns of the variables go to the requirements, HEAD beside GET is left out, the tag is the controller without `Controller`. The request class is the argument of `#[FromRequest]`; its body is read in what the `RequestReader` consumes, or in multipart/form-data when it takes files. The access is the rule of `access_control` that takes the route and `#[IsGranted]` of the method and its class, in the scheme of the first firewall whose pattern takes the path: the roles of the rule are ways in (any of them lets in), the roles of `#[IsGranted]` are needed on each way, a permission of a voter or an expression may deny, `PUBLIC_ACCESS` leaves it open. The rule is found by the access map of Symfony itself, by requests to the route as a caller of the API from outside makes them: from a public address, by http and https, on the hosts of `servers` (any host, of none), by each of its methods and paths. OpenAPI has no way to say who calls from where, so a rule of the addresses of your network (`ips:`) is no part of the security: the description of the operation says it in words ("Called from an address inside (10.0.0.1): access_control lets in anyone."), and the command warns; a rule that tells those requests apart (another rule by host, by scheme, by method, for `/orders` and `/orders/{page}`) is an error, and so is a route let in by its security where no firewall given takes its path: the document would lie. Each status of the failures in the `@throws` of a controller is a response of a `Problem` in `application/problem+json`. The summary and the description of an operation are the first paragraph of the PHPDoc of its controller and the paragraphs after it.

### The document in the repository

With symfony/console too, `bin/console assert:openapi` writes the document, as `config/packages/assert.yaml` says:

```yaml
assert:
    openapi:
        path: '%kernel.project_dir%/openapi.json'   # or .yaml
        title: Shop
        version: 1.0.0
        openapi: '3.1'                              # 3.0, 3.1, 3.2
        security_schemes:
            bearer: { type: bearer, format: JWT }   # basic, apiKey (name, in), openIdConnect (url)
        firewalls:
            '^/api': bearer
        servers:
            - { url: 'https://api.example.com', description: Production }   # or just the url
        base: '%kernel.project_dir%/legacy.json'    # an older document, see below; null by default
        examples: false                             # an example of each pattern (eugene-erg/regular-expression): a promise to readers, so off by default
```

It prints the warnings of the routes and the rules the document is looser than. Commit the file, so a change of the API shows in the review; in CI, `bin/console assert:openapi --check` fails while the file is behind the code.

An application moving to this package a controller at a time keeps the document of the others: `base` (or `--base legacy.json`) is an older document, by hand or of another generator (NelmioApiDocBundle), JSON or YAML, the routes are laid into. What the routes describe replaces it there; what they do not stays as the base has it; the components only the replaced operations needed leave. The command says how many it replaced (`-v` lists them), and refuses what cannot be one document (another schema of the same name, another version of OpenAPI) naming the place and the way out. The base is a file of its own, never the document written. YAML is read by ext-yaml, or by symfony/yaml without it.

## Messages

The messages are those of Assert, in English; the translator of the validator gets them as they are. For other languages, translate the violations with [eugene-erg/assert-icu-i18n-translator](https://github.com/EugeneErg/assert-icu-i18n-translator).

## Development

```bash
composer check   # code style, PHPStan at max, tests, 100% of mutants killed
```

## License

[MIT](LICENSE)
