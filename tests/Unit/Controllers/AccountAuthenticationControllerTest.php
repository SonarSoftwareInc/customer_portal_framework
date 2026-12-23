<?php

use SonarSoftware\CustomerPortalFramework\Controllers\AccountAuthenticationController;
use SonarSoftware\CustomerPortalFramework\Exceptions\AuthenticationException;
use SonarSoftware\CustomerPortalFramework\Tests\Support\FakeSonar;

dataset('account requests', [
    'log in' => [
        fn (AccountAuthenticationController $auth) => $auth->authenticateUser('pat', 'pw'),
        'POST /api/v1/customer_portal/auth',
        ['username' => 'pat', 'password' => 'pw'],
        AuthenticationException::class,
    ],
    'look up an email address' => [
        fn (AccountAuthenticationController $auth) => $auth->lookupEmail(' pat@example.com ', false),
        'POST /api/v1/customer_portal/email_lookup',
        ['email_address' => 'pat@example.com', 'check_if_available' => false],
        InvalidArgumentException::class,
    ],
    'create a login' => [
        fn (AccountAuthenticationController $auth) => $auth->createUser('9', '5', 'pat', 'pw'),
        'PATCH /api/v1/accounts/9/contacts/5',
        ['username' => 'pat', 'password' => 'pw'],
        InvalidArgumentException::class,
    ],
]);

it('sends the request', function (Closure $send, string $request, array $body) {
    $auth = new AccountAuthenticationController();
    $sonar = new FakeSonar($auth, FakeSonar::data(['contact_id' => 5]));

    expect($send($auth)->contact_id)->toBe(5)
        ->and($sonar->requests())->toBe([$request])
        ->and($sonar->body())->toBe($body);
})->with('account requests');

it('passes on the reason Sonar refused it', function (Closure $send, string $request, array $body, string $exception) {
    $auth = new AccountAuthenticationController();
    new FakeSonar($auth, FakeSonar::error(422, 'No.'));

    expect(fn () => $send($auth))->toThrow($exception, 'No.');
})->with('account requests');
