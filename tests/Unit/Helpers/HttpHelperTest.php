<?php

use GuzzleHttp\Psr7\Response;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use SonarSoftware\CustomerPortalFramework\Exceptions\NoResponseException;
use SonarSoftware\CustomerPortalFramework\Helpers\HttpHelper;
use SonarSoftware\CustomerPortalFramework\Tests\Support\FakeSonar;

dataset('request methods', [
    'get' => ['GET', fn (HttpHelper $http) => $http->get('/things/1/')],
    'post' => ['POST', fn (HttpHelper $http) => $http->post('/things/1/', ['a' => 1])],
    'patch' => ['PATCH', fn (HttpHelper $http) => $http->patch('/things/1/', ['a' => 1])],
    'delete' => ['DELETE', fn (HttpHelper $http) => $http->delete('/things/1/')],
]);

it('sends an authenticated request and returns the data', function (string $method, Closure $send) {
    $http = new HttpHelper();
    $sonar = new FakeSonar($http, FakeSonar::data(['id' => 7]));

    expect($send($http))->toEqual((object)['id' => 7]);

    $request = $sonar->request();
    expect($request->getMethod())->toBe($method)
        ->and((string)$request->getUri()->withQuery(''))->toBe('https://sonar.invalid/api/v1/things/1')
        ->and($request->getHeaderLine('Authorization'))->toBe('Basic ' . base64_encode('portal:secret'));
})->with('request methods');

it('sends the array as JSON', function (string $method) {
    $http = new HttpHelper();
    $sonar = new FakeSonar($http, FakeSonar::data(null));

    $http->$method('things', ['name' => 'Zoë', 'nested' => ['x' => null]]);

    expect($sonar->body())->toBe(['name' => 'Zoë', 'nested' => ['x' => null]])
        ->and($sonar->request()->getHeaderLine('Content-Type'))->toContain('application/json');
})->with(['post', 'patch']);

it('asks for the given page, as a number', function (mixed $page, string $expected) {
    $http = new HttpHelper();
    $sonar = new FakeSonar($http, FakeSonar::data([]));

    $http->get('things', $page);

    expect($sonar->requests())->toBe(["GET /api/v1/things?page=$expected"]);
})->with([[3, '3'], ['2', '2'], ['2&limit=1', '2']]);

it('limits how long every request may take', function (string $method, Closure $send) {
    $http = new HttpHelper();
    $sonar = new FakeSonar($http, FakeSonar::data(null));

    $send($http);

    expect($sonar->option('timeout'))->toBe(HttpHelper::TIMEOUT)
        ->and($sonar->option('connect_timeout'))->toBe(HttpHelper::CONNECT_TIMEOUT);
})->with('request methods');

it('lets a post take longer when asked to', function () {
    $http = new HttpHelper();
    $sonar = new FakeSonar($http, FakeSonar::data(null));

    $http->post('things', [], HttpHelper::PAYMENT_TIMEOUT);

    expect($sonar->option('timeout'))->toBe(100);
});

it('fetches every page until one is empty', function () {
    $http = new HttpHelper();
    $sonar = new FakeSonar($http, FakeSonar::data([1, 2]), FakeSonar::data([3]), FakeSonar::data([]));

    expect($http->getAll('things'))->toBe([1, 2, 3])
        ->and($sonar->requests())->toBe([
            'GET /api/v1/things?page=1',
            'GET /api/v1/things?page=2',
            'GET /api/v1/things?page=3',
        ]);
});

it('throws the message Sonar gave', function (string $method, Closure $send) {
    $http = new HttpHelper();
    new FakeSonar($http, FakeSonar::error(422, 'That is not valid.'));

    expect(fn () => $send($http))->toThrow(ApiException::class, 'That is not valid.');
})->with('request methods');

it('joins the messages of a validation error', function () {
    $http = new HttpHelper();
    new FakeSonar($http, FakeSonar::error(422, ['name' => ['Too short.', 'Too plain.'], 'zip' => 'Missing.']));

    expect(fn () => $http->get('things'))->toThrow(ApiException::class, 'Too short., Too plain., Missing.');
});

it('describes an error that Sonar did not send', function (string $body) {
    $http = new HttpHelper();
    new FakeSonar($http, new Response(404, [], $body));

    expect(fn () => $http->get('things'))
        ->toThrow(ApiException::class, 'The Sonar API returned an unexpected response (HTTP 404).');
})->with([
    'HTML' => '<html>Not found</html>',
    'empty' => '',
    'no error' => '{"data":1}',
    'error is a string' => '{"error":"nope"}',
    'error has no message' => '{"error":{"status_code":404}}',
]);

it('says that a refusal is final', function () {
    $http = new HttpHelper();
    new FakeSonar($http, FakeSonar::error(422, 'Declined.'));

    expect(fn () => $http->post('things', []))->toThrow(function (ApiException $e) {
        expect($e)->not->toBeInstanceOf(NoResponseException::class);
    });
});

it('says that a request that timed out may have been processed', function (string $method, Closure $send) {
    $http = new HttpHelper();
    new FakeSonar($http, timeout());

    expect(fn () => $send($http))->toThrow(
        NoResponseException::class,
        'The Sonar API did not respond. The request may still have been processed.'
    );
})->with('request methods');

it('says that Sonar could not be reached when the request was never sent', function () {
    $http = new HttpHelper();
    new FakeSonar($http, connectionRefused());

    expect(fn () => $http->post('things', []))->toThrow(function (ApiException $e) {
        expect($e)->not->toBeInstanceOf(NoResponseException::class)
            ->and($e->getMessage())->toBe('The Sonar API could not be reached.');
    });
});

it('says that a request answered with a server error may have been processed', function (string $method, Closure $send) {
    $http = new HttpHelper();
    new FakeSonar($http, FakeSonar::error(500, 'Something broke.'));

    expect(fn () => $send($http))->toThrow(NoResponseException::class, 'Something broke.');
})->with('request methods');

it('says the same when the server error did not come from Sonar', function (int $status) {
    $http = new HttpHelper();
    new FakeSonar($http, new Response($status, [], '<html>Bad gateway</html>'));

    expect(fn () => $http->post('things', []))->toThrow(
        NoResponseException::class,
        "The Sonar API returned an unexpected response (HTTP $status)."
    );
})->with([500, 502, 503, 504]);

it('says that a request may have been processed when its success cannot be read', function (string $method, Closure $send) {
    $http = new HttpHelper();
    new FakeSonar($http, new Response(200, [], '<html>Welcome</html>'));

    expect(fn () => $send($http))->toThrow(
        NoResponseException::class,
        'The Sonar API returned an unexpected response (HTTP 200).'
    );
})->with('request methods');

it('cannot read a success without data', function (string $body) {
    $http = new HttpHelper();
    new FakeSonar($http, new Response(201, [], $body));

    expect(fn () => $http->post('things', []))->toThrow(
        NoResponseException::class,
        'The Sonar API returned an unexpected response (HTTP 201).'
    );
})->with([
    'empty' => '',
    'cut off' => '{"data":{"id":',
    'no data' => '{"id":7}',
    'not an object' => '[1]',
]);
