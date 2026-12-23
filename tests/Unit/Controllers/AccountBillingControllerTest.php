<?php

use GuzzleHttp\Psr7\Response;
use SonarSoftware\CustomerPortalFramework\Controllers\AccountBillingController;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use SonarSoftware\CustomerPortalFramework\Exceptions\NoResponseException;
use SonarSoftware\CustomerPortalFramework\Helpers\HttpHelper;
use SonarSoftware\CustomerPortalFramework\Tests\Support\FakeSonar;

const CARD_ADDRESS = ['line1' => '1 Main St', 'city' => 'Madison', 'state' => 'WI', 'zip' => '53703', 'country' => 'US'];

it('reads billing data', function (string $method, array $arguments, string $path) {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data([['id' => 1]]));

    expect($billing->$method(...$arguments))->toEqual([(object)['id' => 1]])
        ->and($sonar->requests())->toBe(["GET /api/v1/accounts/9/$path"]);
})->with([
    ['getInvoices', ['9', 2], 'invoices?page=2'],
    ['getServices', ['9', 2], 'services?page=2'],
    ['getInvoicePdf', ['9', '4'], 'invoices/4/pdf?page=1'],
    ['getInvoicesOutstanding', ['9'], 'invoices/outstanding?page=1'],
    ['getDebits', ['9', 2], 'transactions/debits?page=2'],
    ['getDiscounts', ['9', 2], 'transactions/discounts?page=2'],
    ['getPayments', ['9', 2], 'transactions/payments?page=2'],
    ['getAccountBillingDetails', ['9'], 'billing_details?page=1'],
]);

it('leaves out payment methods that cannot be used', function (string $method, array $ids) {
    $billing = new AccountBillingController();
    new FakeSonar($billing, FakeSonar::data([
        ['id' => 1, 'type' => 'credit card', 'expiration_year' => '2027', 'expiration_month' => '1'],
        ['id' => 2, 'type' => 'credit card', 'expiration_year' => '2026', 'expiration_month' => '5'],
        ['id' => 3, 'type' => 'credit card', 'expiration_year' => '27', 'expiration_month' => '1'],
        ['id' => 4, 'type' => 'bank account'],
    ]));

    expect(array_column($billing->$method(9), 'id'))->toBe($ids);
})->with([
    ['getValidCreditCards', [1]],
    ['getValidPaymentMethods', [1, 4]],
]);

it('pays once with a card', function () {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['success' => true]));

    expect($billing->makeCreditCardPayment(9, creditCard(), ' 10.50 ', false, 'track-1')->success)->toBeTrue()
        ->and($sonar->requests())->toBe(['POST /api/v1/accounts/9/transactions/one_time_credit_card_payment'])
        ->and($sonar->option('timeout'))->toBe(HttpHelper::PAYMENT_TIMEOUT)
        ->and($sonar->body())->toEqual(CARD_ADDRESS + [
            'number' => '4111111111111111',
            'expiration_month' => '07',
            'expiration_year' => '2027',
            'amount' => '10.50',
            'name_on_account' => 'Pat Doe',
            'cvc' => '123',
            'payment_tracker_id' => 'track-1',
            'email_payment_receipt' => true,
        ]);
});

it('pays once with a tokenized card', function () {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['success' => true]));

    expect($billing->makeTokenizedCreditCardPayment(9, tokenizedCard(), '10.50', false, 'track-1')->success)->toBeTrue()
        ->and($sonar->requests())->toBe(['POST /api/v1/accounts/9/transactions/one_time_tokenized_credit_card_payment'])
        ->and($sonar->option('timeout'))->toBe(HttpHelper::PAYMENT_TIMEOUT)
        ->and($sonar->body())->toEqual(CARD_ADDRESS + [
            'customer_profile_id' => 'cus_1',
            'credit_card_type' => 'VISA',
            'name_on_card' => 'Pat Doe',
            'token' => 'tok_1',
            'expiration_month' => '07',
            'expiration_year' => '2027',
            'masked_number' => '1111',
            'amount' => '10.50',
            'payment_tracker_id' => 'track-1',
            'email_payment_receipt' => true,
        ]);
});

it('lets a refused one time payment through as an exception', function () {
    $billing = new AccountBillingController();
    new FakeSonar($billing, FakeSonar::error(422, 'Declined.'));

    expect(fn () => $billing->makeCreditCardPayment(9, creditCard(), 10))->toThrow(ApiException::class, 'Declined.');
});

dataset('save and pay', [
    'card' => [
        fn (AccountBillingController $billing) => $billing->makeCreditCardPayment(9, creditCard(), '10.50', true, 'track-1'),
        'payment_methods',
    ],
    'tokenized card' => [
        fn (AccountBillingController $billing) => $billing->makeTokenizedCreditCardPayment(9, tokenizedCard(), '10.50', true, 'track-1'),
        'tokenized_payment_method',
    ],
]);

it('saves a card for autopay and pays with it', function (Closure $pay, string $path) {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['id' => 7]), FakeSonar::data(['success' => true]));

    expect($pay($billing)->success)->toBeTrue()
        ->and($sonar->requests())->toBe([
            "POST /api/v1/accounts/9/$path",
            'POST /api/v1/accounts/9/transactions/payments',
        ])
        ->and($sonar->body(0)['auto'])->toBeTrue()
        ->and($sonar->body(1))->toEqual([
            'payment_method_id' => 7,
            'amount' => '10.50',
            'auto_apply' => true,
            'payment_tracker_id' => 'track-1',
            'email_payment_receipt' => true,
        ]);
})->with('save and pay');

it('does not pay when the card is not saved', function (Closure $pay, string $path, mixed $response, string $message) {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, $response, FakeSonar::data(['success' => true]));

    expect($pay($billing))->toEqual((object)['success' => false, 'message' => $message])
        ->and($sonar->unusedResponses())->toBe(1);
})->with('save and pay')->with([
    'refused' => [FakeSonar::error(422, 'Declined.'), 'Card with autopay storage failed: Declined.'],
    'no ID' => [FakeSonar::data(['success' => false]), 'Card creation failed'],
]);

it('says that the card was saved when only the payment is refused', function (Closure $pay) {
    $billing = new AccountBillingController();
    new FakeSonar($billing, FakeSonar::data(['id' => 7]), FakeSonar::error(422, 'Declined.'));

    expect($pay($billing))->toEqual((object)[
        'success' => false,
        'message' => 'Card with autopay stored but payment failed: Declined.',
    ]);
})->with('save and pay');

dataset('unknown outcomes', [
    'timeout' => [timeout(), 'The Sonar API did not respond. The request may still have been processed.'],
    'server error' => [FakeSonar::error(500, 'Something broke.'), 'Something broke.'],
    'proxy error' => [new Response(502, [], '<html></html>'), 'The Sonar API returned an unexpected response (HTTP 502).'],
    'unreadable success' => [new Response(200, [], ''), 'The Sonar API returned an unexpected response (HTTP 200).'],
]);

it('does not pay when it is unknown whether the card was saved', function (Closure $pay, string $path, mixed $response, string $reason) {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, $response, FakeSonar::data(['success' => true]));

    expect(fn () => $pay($billing))->toThrow(
        NoResponseException::class,
        "Card with autopay storage outcome unknown, no payment attempted: $reason"
    )->and($sonar->unusedResponses())->toBe(1);
})->with('save and pay')->with('unknown outcomes');

it('says that the card was saved when it is unknown whether the payment went through', function (Closure $pay, string $path, mixed $response, string $reason) {
    $billing = new AccountBillingController();
    new FakeSonar($billing, FakeSonar::data(['id' => 7]), $response);

    expect(fn () => $pay($billing))->toThrow(
        NoResponseException::class,
        "Card with autopay stored but payment outcome unknown: $reason"
    );
})->with('save and pay')->with('unknown outcomes');

it('says when the outcome of a one time payment is unknown', function (Closure $pay, mixed $response, string $reason) {
    $billing = new AccountBillingController();
    new FakeSonar($billing, $response);

    expect(fn () => $pay($billing))->toThrow(NoResponseException::class, $reason);
})->with([
    'card' => fn (AccountBillingController $billing) => $billing->makeCreditCardPayment(9, creditCard(), 10),
    'tokenized card' => fn (AccountBillingController $billing) => $billing->makeTokenizedCreditCardPayment(9, tokenizedCard(), 10),
    'saved card' => fn (AccountBillingController $billing) => $billing->makePaymentUsingExistingPaymentMethod(9, 7, 10),
])->with('unknown outcomes');

it('saves a card', function () {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['id' => 7]));

    $billing->createCreditCard(9, creditCard(), 0);

    expect($sonar->requests())->toBe(['POST /api/v1/accounts/9/payment_methods'])
        ->and($sonar->option('timeout'))->toBe(HttpHelper::PAYMENT_TIMEOUT)
        ->and($sonar->body())->toEqual(CARD_ADDRESS + [
            'type' => 'credit card',
            'account_number' => '4111111111111111',
            'expiration_month' => '07',
            'expiration_year' => '2027',
            'name_on_account' => 'Pat Doe',
            'cvc' => '123',
            'auto' => false,
        ]);
});

it('saves a tokenized card', function () {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['id' => 7]));

    $billing->createTokenizedCreditCard(9, tokenizedCard());

    expect($sonar->requests())->toBe(['POST /api/v1/accounts/9/tokenized_payment_method'])
        ->and($sonar->option('timeout'))->toBe(HttpHelper::PAYMENT_TIMEOUT)
        ->and($sonar->body())->toEqual(CARD_ADDRESS + [
            'payment_processor_customer_profile_id' => 'cus_1',
            'token' => 'tok_1',
            'type' => 'credit card',
            'identifier' => '1111',
            'expiration_month' => '07',
            'expiration_year' => '2027',
            'auto' => true,
            'name_on_account' => 'Pat Doe',
            'card_type' => 'visa',
        ]);
});

it('saves a bank account', function (array $address, array $expected) {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['id' => 8]));

    $billing->createBankAccount(9, bankAccount(), true, $address);

    expect($sonar->requests())->toBe(['POST /api/v1/accounts/9/payment_methods'])
        ->and($sonar->option('timeout'))->toBe(HttpHelper::PAYMENT_TIMEOUT)
        ->and($sonar->body())->toEqual($expected + [
            'type' => 'bank account',
            'account_number' => '000123456789',
            'routing_number' => '011000015',
            'name_on_account' => 'Pat Doe',
            'account_type' => 'checking',
            'auto' => true,
        ]);
})->with([
    'with an address' => [CARD_ADDRESS, CARD_ADDRESS],
    'without one' => [[], ['line1' => null, 'city' => null, 'state' => null, 'zip' => null, 'country' => null]],
]);

it('records a PayPal payment with two decimals', function () {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['success' => true]));

    $billing->storePayPalPayment(9, 1234.5, ' PAY-1 ');

    expect($sonar->requests())->toBe(['POST /api/v1/accounts/9/transactions/paypal_payments'])
        ->and($sonar->body())->toEqual([
            'amount' => '1234.50',
            'transaction_id' => 'PAY-1',
            'email_payment_receipt' => true,
        ]);
});

it('changes and deletes a payment method', function () {
    $billing = new AccountBillingController();
    $sonar = new FakeSonar($billing, FakeSonar::data(['id' => 7]), FakeSonar::data(['success' => true]));

    $billing->setAutoOnPaymentMethod('9', '7', 1);
    $billing->deletePaymentMethodByID('9', '7');

    expect($sonar->requests())->toBe([
        'PATCH /api/v1/accounts/9/payment_methods/7/toggle_auto',
        'DELETE /api/v1/accounts/9/payment_methods/7',
    ])->and($sonar->body(0))->toBe(['auto' => true]);
});
