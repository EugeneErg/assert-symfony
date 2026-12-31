<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\OpenApi;

use EugeneErg\AssertOpenApi\Http\BaseDocument;
use EugeneErg\AssertOpenApi\Http\DocumentBuilder;
use EugeneErg\AssertOpenApi\Http\DocumentFile;
use EugeneErg\AssertOpenApi\Http\SecuritySchemes;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Servers;
use EugeneErg\OpenApi\Servers\Server;
use EugeneErg\OpenApi\Version;
use InvalidArgumentException;
use LogicException;
use Override;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\RouterInterface;

/**
 * Writes the document of OpenAPI of the routes into a file of the repository; with --check, only tells whether the
 * file is the document of the routes as they are, for a CI that refuses a document left behind the code.
 *
 *     bin/console assert:openapi
 *     bin/console assert:openapi docs/openapi.yaml --check
 */
#[AsCommand('assert:openapi', 'Writes the document of OpenAPI of the routes, or checks it is current')]
final class DocumentCommand extends Command
{
    /**
     * @param array<string, array<string, mixed>>                 $securitySchemes as SecuritySchemes::of() takes them
     * @param list<array{url: string, description?: null|string}> $servers         where the API is served
     * @param string                                              $openapi         the version of OpenAPI: "3.0", "3.1", "3.2" or
     *                                                                             a full one, "3.1.1"
     * @param null|string                                         $base            an older document the routes are laid into
     * @param bool                                                $examples        an example of each pattern of a string
     */
    public function __construct(
        private readonly RouterInterface $router,
        private readonly RouteDescriber $describer,
        private readonly string $path,
        private readonly string $title = 'API',
        private readonly string $version = '1.0.0',
        private readonly string $openapi = '3.1',
        private readonly array $securitySchemes = [],
        private readonly array $servers = [],
        private readonly ?string $base = null,
        private readonly bool $examples = false,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::OPTIONAL, 'The file of the document, JSON or YAML by its name', $this->path)
            ->addOption('check', null, InputOption::VALUE_NONE, 'Only check the file is current: fails when it is not')
            ->addOption('base', null, InputOption::VALUE_REQUIRED, 'An older document, JSON or YAML, the routes are laid into', $this->base)
        ;
    }

    /**
     * @throws InvalidArgumentException a version of OpenAPI or a security scheme the configuration has wrong
     * @throws RuntimeException         a file that cannot be written
     * @throws LogicException           routes granted where no firewall given takes them
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $described = $this->describer->describe($this->router->getRouteCollection());
        $document = (new DocumentBuilder(
            new Info($this->title, $this->version),
            SecuritySchemes::of($this->securitySchemes),
            self::version($this->openapi),
            servers: $this->servers === [] ? null : new Servers(...array_map(
                static fn(array $server): Server => new Server($server['url'], $server['description'] ?? null),
                $this->servers,
            )),
            examples: $this->examples,
        ))->build($described->routes);

        /** @var string $path an argument of a default */
        $path = $input->getArgument('path');
        $file = new DocumentFile($path);

        foreach ($described->warnings as $warning) {
            $io->warning($warning);
        }

        /** @var null|string $base an option of a value */
        $base = $input->getOption('base');

        try {
            $merged = $base === null || $base === '' ? null : (new BaseDocument($base))->merge($document, $file->path);
        } catch (RuntimeException $exception) { // MergeException among them
            $io->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($merged === null ? [] : $merged->warnings as $warning) {
            $io->warning($warning);
        }

        if ($merged !== null && $merged->replaced !== []) {
            $io->note(\sprintf('The routes replace %d of the base %s%s', \count($merged->replaced), $base, $output->isVerbose() ? ': ' . implode(', ', $merged->replaced) : ' (-v lists them).'));
        }

        foreach ($document->unexpressed as $unexpressed) {
            $io->note(\sprintf('The document does not say %s of %s: %s', $unexpressed->rule, $unexpressed->path, $unexpressed->reason));
        }

        foreach ($document->notes as $note) {
            $io->warning(\sprintf('The %s of %s is worth a second look: %s', $note->rule, $note->path, $note->message));
        }

        if ($input->getOption('check') === true) {
            if ($file->isCurrent($merged ?? $document->openapi)) {
                $io->success(\sprintf('%s is the document of the routes.', $file->path));

                return self::SUCCESS;
            }

            $io->error(\sprintf('%s is not the document of the routes: run bin/console assert:openapi and commit it.', $file->path));

            return self::FAILURE;
        }

        $file->write($merged ?? $document->openapi);
        $io->success(\sprintf('%s is written: %d routes.', $file->path, \count($described->routes)));

        return self::SUCCESS;
    }

    /**
     * @throws InvalidArgumentException a version OpenAPI does not have
     */
    private static function version(string $version): Version
    {
        // "3.1" is the first of its feature set, 3.1.0
        return Version::tryFrom(substr_count($version, '.') === 1 ? $version . '.0' : $version) ?? throw new InvalidArgumentException(\sprintf(
            '%s is no version of OpenAPI: "3.0", "3.1" or "3.2".',
            $version,
        ));
    }
}
