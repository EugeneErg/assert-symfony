<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use EugeneErg\Assert\ValidationException;
use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Formats\Text;
use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\AssertSymfony\Http\ClientRequestWriter;
use EugeneErg\AssertSymfony\Http\ClientResponseReader;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use EugeneErg\AssertSymfony\Http\UploadedFiles;
use EugeneErg\AssertSymfony\Tests\Fixtures\ShowOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use SplFileInfo;
use stdClass;
use EugeneErg\Assert\Assert;

/**
 * @internal
 */
#[CoversClass(RequestReader::class)]
#[CoversClass(ResponseWriter::class)]
#[CoversClass(ClientRequestWriter::class)]
#[CoversClass(ClientResponseReader::class)]
#[CoversClass(UploadedFiles::class)]
final class HttpTest extends TestCase
{
    /**
     * @throws UnreadableInput
     * @throws ValidationException
     */
    public function testARequestBecomesAnObject(): void
    {
        $request = Request::create('/orders/7?page=2', 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUEST_ID' => 'r'], cookies: ['session' => 's', 'skip' => ['x']], content: '{"note": "n"}');
        $request->attributes->set('_route_params', ['id' => '7', 'object' => new stdClass()]);
        $request->headers->set('X-None', [null, 'a']); // @phpstan-ignore argument.type (a null the bag holds, as all() says it may)
        $input = (new RequestReader())->read($request);

        self::assertEquals(new ShowOrder(7, 'r', 2, 's', 'n'), $input->hydrate(ShowOrder::class));
        self::assertSame(['id' => '7'], $input->path);
        self::assertSame(['a'], $input->headers['x-none'] ?? null);
        self::assertSame(['session' => 's'], $input->cookies);
        self::assertFalse($input->textual);
        self::assertSame(['id' => '8'], (new RequestReader())->read($request, ['id' => '8'])->path);
    }

    /**
     * @throws UnreadableInput
     * @throws FileException
     */
    public function testAFormWithFiles(): void
    {
        $file = new UploadedFile(__FILE__, 'photo.jpg', test: true);
        $request = Request::create('/', 'POST', ['chat_id' => '5', 'nested' => ['a' => '1']], files: ['p1' => $file, 'nested' => ['b' => $file]], server: ['CONTENT_TYPE' => 'multipart/form-data; boundary=x']);
        $input = (new RequestReader())->read($request);

        self::assertSame(['chat_id' => '5', 'nested' => ['a' => '1', 'b' => $file], 'p1' => $file], $input->body);
        self::assertTrue($input->textual);
        self::assertSame(['p1' => $file, 'nested' => ['b' => $file]], $input->files);
        self::assertSame([], $input->path);
    }

    /**
     * @throws UnreadableInput
     */
    public function testOtherBodies(): void
    {
        $text = (new RequestReader())->read(Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'text/plain'], content: 'hi'));
        $request = Request::create('/');
        $request->headers->remove('Content-Type');
        $none = (new RequestReader())->read($request);
        $csv = (new RequestReader((new Decoders())->with('text/csv', new Fixtures\Csv())))->read(Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'text/csv'], content: 'a;b'));

        self::assertSame(['hi', true, null, false, ['a', 'b']], [$text->body, $text->textual, $none->body, $none->textual, $csv->body]);
    }

    /**
     * @throws UnreadableInput
     */
    public function testABadBody(): void
    {
        $this->expectException(UnreadableInput::class);

        (new RequestReader())->read(Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{'));
    }

    public function testAResponse(): void
    {
        $response = (new ResponseWriter())->write(new Output(headers: ['X-A' => ['1']], cookies: ['a' => 'x y'], body: ['note' => 'n']), 201);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('1', $response->headers->get('X-A'));
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame('{"note":"n"}', $response->getContent());
        self::assertSame([['a', 'x y']], array_map(static fn($cookie): array => [$cookie->getName(), $cookie->getValue()], $response->headers->getCookies()));
        self::assertSame('hi', (new ResponseWriter(new Text()))->write(new Output(body: 'hi'))->getContent());

        $empty = (new ResponseWriter())->write(new Output());

        self::assertSame([200, '', false], [$empty->getStatusCode(), $empty->getContent(), $empty->headers->has('Content-Type')]);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws HttpExceptionInterface
     * @throws UnreadableInput
     */
    public function testAnApiCalledAndItsAnswer(): void
    {
        $sent = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            /** @var array{body?: string, normalized_headers: array<string, list<string>>} $options as the client gives them */
            $sent = [$method, $url, $options['body'] ?? null, $options['normalized_headers']['x-request-id'] ?? null, $options['normalized_headers']['cookie'] ?? null];

            return new MockResponse('{"title": "No"}', ['http_code' => 404, 'response_headers' => ['Content-Type' => 'application/problem+json']]);
        });
        $response = (new ClientRequestWriter($client))->write(Output::of(new ShowOrder(7, 'r', 2, 's', 'n')), 'POST', 'https://api.test/orders/{id}');
        $answer = (new ClientResponseReader())->read($response);

        self::assertSame(['POST', 'https://api.test/orders/7?page=2', '{"note":"n"}', ['X-Request-Id: r'], ['Cookie: session=s']], $sent);
        self::assertSame(['title' => 'No'], $answer->body);
        self::assertSame(['application/problem+json'], $answer->headers['content-type'] ?? null);
        self::assertFalse($answer->textual);

        $text = (new ClientResponseReader())->read((new MockHttpClient(new MockResponse('a,b', ['response_headers' => ['Content-Type' => 'text/plain']])))->request('GET', 'https://api.test/'));
        $bare = (new ClientResponseReader((new Decoders())->with('text/csv', new Fixtures\Csv())))->read((new MockHttpClient(new MockResponse('a;b', ['response_headers' => ['Content-Type' => 'text/csv']])))->request('GET', 'https://api.test/'));

        self::assertSame(['a,b', true, ['a', 'b']], [$text->body, $text->textual, $bare->body]);
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function testNoBodySent(): void
    {
        $sent = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = $options['body'] ?? null;

            return new MockResponse();
        });
        (new ClientRequestWriter($client, new Text()))->write(new Output(), 'GET', 'https://api.test/');

        self::assertNull($sent);
    }

    /**
     * @throws FileException
     */
    public function testUploadedFilesByTheNameTheyCameWith(): void
    {
        $file = new UploadedFile(__FILE__, 'photo.jpg', test: true);

        self::assertSame(['photo.jpg', null], [(UploadedFiles::name())($file), (UploadedFiles::name())(new SplFileInfo(__FILE__))]);
        self::assertStringContainsString('filename="photo.jpg"', UploadedFiles::multipart('B')->encode(['f' => $file]));
        self::assertSame('B', UploadedFiles::multipart('B')->boundary);
        self::assertNotSame('', UploadedFiles::multipart()->boundary);
    }

    /**
     * @throws FileException
     */
    public function testAssertReadsTheNameAnUploadedFileCameWith(): void
    {
        $file = new UploadedFile(__FILE__, 'photo.jpg', test: true);

        self::assertTrue(Assert::extension(Assert::value(), ['jpg'])->validate($file));
        self::assertFalse(Assert::extension(Assert::value(), ['php'])->validate($file));
    }
}
