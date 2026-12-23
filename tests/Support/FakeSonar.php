<?php

namespace SonarSoftware\CustomerPortalFramework\Tests\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use ReflectionProperty;
use SonarSoftware\CustomerPortalFramework\Helpers\HttpHelper;
use Throwable;

/**
 * Answers the requests of an HttpHelper, or of a controller that has one, with prepared responses and records them.
 */
class FakeSonar
{
    /** @var array<int, array{request: RequestInterface, options: array}> */
    private array $history = [];

    private MockHandler $responses;

    public function __construct(object $target, Response|Throwable ...$responses)
    {
        $helper = $target instanceof HttpHelper
            ? $target
            : (new ReflectionProperty($target, 'httpHelper'))->getValue($target);

        $this->responses = new MockHandler($responses);
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->history));

        // Keep the options the helper gave its own client, so the tests see the timeouts it really uses.
        $guzzle = new ReflectionProperty($helper, 'guzzle');
        $config = (new ReflectionProperty(Client::class, 'config'))->getValue($guzzle->getValue($helper));
        $guzzle->setValue($helper, new Client(['handler' => $stack] + $config));
    }

    /** A successful response, in the envelope Sonar uses. */
    public static function data(mixed $data): Response
    {
        return new Response(200, [], json_encode(['data' => $data]));
    }

    /** An error response, in the envelope Sonar uses. */
    public static function error(int $status, mixed $message): Response
    {
        return new Response($status, [], json_encode(['error' => ['status_code' => $status, 'message' => $message]]));
    }

    /** @return string[] every request so far, as "METHOD path?query" */
    public function requests(): array
    {
        return array_map(
            fn (array $sent) => $sent['request']->getMethod() . ' ' . $sent['request']->getRequestTarget(),
            $this->history
        );
    }

    public function request(int $index = 0): RequestInterface
    {
        return $this->history[$index]['request'];
    }

    /** The decoded JSON body of a request. */
    public function body(int $index = 0): array
    {
        return json_decode((string)$this->request($index)->getBody(), true);
    }

    /** A Guzzle option a request was sent with. */
    public function option(string $name, int $index = 0): mixed
    {
        return $this->history[$index]['options'][$name] ?? null;
    }

    public function unusedResponses(): int
    {
        return $this->responses->count();
    }
}
