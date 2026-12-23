<?php

use SonarSoftware\CustomerPortalFramework\Models\CreditCard;
use SonarSoftware\CustomerPortalFramework\Models\TokenizedCreditCard;

it('stores a card', function () {
    $card = new CreditCard(cardValues(['name' => ' Pat Doe ']));

    expect($card->getName())->toBe('Pat Doe')
        ->and($card->getNumber())->toBe('4111111111111111')
        ->and($card->getExpirationMonth())->toBe('07')
        ->and($card->getExpirationYear())->toBe('2027')
        ->and($card->getLine1())->toBe('1 Main St')
        ->and($card->getCity())->toBe('Madison')
        ->and($card->getState())->toBe('WI')
        ->and($card->getZip())->toBe('53703')
        ->and($card->getCountry())->toBe('US')
        ->and($card->getCvc())->toBe('123');
});

it('stores a tokenized card', function () {
    $card = new TokenizedCreditCard(tokenizedCardValues(['identifier' => 42]));

    expect($card->getToken())->toBe('tok_1')
        ->and($card->getCustomerId())->toBe('cus_1')
        ->and($card->getIdentifier())->toBe('0042')
        ->and($card->getCardType())->toBe('visa')
        ->and($card->getName())->toBe('Pat Doe')
        ->and($card->getExpirationMonth())->toBe('07')
        ->and($card->getExpirationYear())->toBe('2027')
        ->and($card->getLine1())->toBe('1 Main St')
        ->and($card->getCity())->toBe('Madison')
        ->and($card->getState())->toBe('WI')
        ->and($card->getZip())->toBe('53703')
        ->and($card->getCountry())->toBe('US');
});

it('requires every field of a card', function (string $key, string $message) {
    expect(fn () => new CreditCard(array_diff_key(cardValues(), [$key => 0])))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    ['name', 'You must supply a name.'],
    ['number', 'You must supply a credit card number.'],
    ['expiration_month', 'You must supply an expiration month'],
    ['expiration_year', 'You must supply an expiration year.'],
    ['line1', 'Line 1 of the address is missing.'],
    ['city', 'The city of the address is missing.'],
    ['zip', 'The ZIP/postal code of the address is missing.'],
    ['country', 'The country of the address is missing.'],
]);

it('requires every field of a tokenized card', function (string $key, string $message) {
    expect(fn () => new TokenizedCreditCard(array_diff_key(tokenizedCardValues(), [$key => 0])))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    ['token', 'You must supply a credit card token.'],
    ['card_type', 'You must supply a card type.'],
    ['identifier', 'You must supply a credit card identifier.'],
    ['expiration_year', 'You must supply an expiration year.'],
    ['expiration_month', 'You must supply an expiration month'],
    ['line1', 'Line 1 of the address is missing.'],
    ['city', 'The city of the address is missing.'],
    ['state', 'The state of the address is missing.'],
    ['zip', 'The ZIP/postal code of the address is missing.'],
    ['country', 'The country of the address is missing.'],
    ['name', 'You must supply a name.'],
]);

it('refuses a wrong card number or CVC', function (array $values, string $message) {
    expect(fn () => new CreditCard(cardValues($values)))->toThrow(InvalidArgumentException::class, $message);
})->with([
    [['number' => '4111111111111112'], 'The credit card number is not valid.'],
    [['cvc' => '1234'], 'The CVC is not valid.'],
    [['number' => '378282246310005', 'cvc' => '12345'], 'The CVC is not valid.'],
]);

it('refuses a CVC that is not 3 or 4 digits', function (mixed $cvc) {
    expect(fn () => new CreditCard(cardValues(['cvc' => $cvc])))
        ->toThrow(InvalidArgumentException::class, 'The CVC is not valid.');
})->with(['letters' => 'abc', 'too short' => '12', 'zero' => 0, 'empty' => '', 'null' => [null]]);

it('refuses a card without a CVC', function () {
    expect(fn () => new CreditCard(array_diff_key(cardValues(), ['cvc' => 0])))
        ->toThrow(InvalidArgumentException::class, 'The CVC is not valid.');
});

it('accepts a CVC as a number or with spaces around it', function (mixed $cvc) {
    expect((new CreditCard(cardValues(['cvc' => $cvc])))->getCvc())->toBe('123');
})->with([123, ' 123 ']);

it('accepts a CVC with leading zeros', function () {
    expect((new CreditCard(cardValues(['cvc' => '007'])))->getCvc())->toBe('007');
});

dataset('card models', [
    'card' => [fn (array $values) => new CreditCard(cardValues($values))],
    'tokenized card' => [fn (array $values) => new TokenizedCreditCard(tokenizedCardValues($values))],
]);

it('refuses an expired card or a wrong address', function (Closure $make, array $values, string $message) {
    expect(fn () => $make($values))->toThrow(InvalidArgumentException::class, $message);
})->with('card models')->with([
    [['expiration_year' => '2025'], 'Expiration date is invalid.'],
    [['country' => 'XX'], 'XX is not a valid country.'],
    [['state' => 'Wisconsin'], 'Wisconsin is not a valid state.'],
    [['country' => 'AD', 'state' => 'WI'], 'WI is not a valid state.'],
]);

it('accepts the name of a subdivision outside the US, Canada and the UK', function (Closure $make) {
    expect($make(['country' => 'AD', 'state' => 'Canillo'])->getState())->toBe('Canillo');
})->with('card models');

it('accepts a country without subdivisions', function (Closure $make) {
    expect($make(['country' => 'GU', 'state' => ''])->getCountry())->toBe('GU');
})->with('card models');
