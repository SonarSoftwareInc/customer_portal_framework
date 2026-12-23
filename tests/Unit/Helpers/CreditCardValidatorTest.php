<?php

use Carbon\Carbon;
use SonarSoftware\CustomerPortalFramework\Helpers\CreditCardType;
use SonarSoftware\CustomerPortalFramework\Helpers\CreditCardValidator;

it('recognizes the card type', function (string $number, string $type) {
    expect(CreditCardValidator::validCreditCard($number))
        ->toBe(['valid' => true, 'number' => $number, 'type' => $type]);
})->with([
    ['4111111111111111', CreditCardType::VISA],
    ['4222222222222', CreditCardType::VISA],
    ['4917300800000000', CreditCardType::VISAELECTRON],
    ['5555555555554444', CreditCardType::MASTERCARD],
    ['2223003122003222', CreditCardType::MASTERCARD],
    ['378282246310005', CreditCardType::AMEX],
    ['30569309025904', CreditCardType::DINERSCLUB],
    ['6011111111111117', CreditCardType::DISCOVER],
    ['3530111333300000', CreditCardType::JCB],
    ['6759649826438453', CreditCardType::MAESTRO],
    ['5019717010103742', CreditCardType::DANKORT],
    ['6007220000000004', CreditCardType::FORBRUGSFORENINGEN],
]);

it('does not check the Luhn digit of a UnionPay card', function () {
    expect(CreditCardValidator::validCreditCard('8800000000000001')['type'])->toBe(CreditCardType::UNIONPAY);
});

it('ignores spaces and dashes', function () {
    expect(CreditCardValidator::validCreditCard('4111-1111 1111-1111')['number'])->toBe('4111111111111111');
});

it('refuses a number that is not a card', function (?string $number) {
    expect(CreditCardValidator::validCreditCard($number))->toBe(['valid' => false, 'number' => '', 'type' => '']);
})->with([
    'wrong check digit' => '4111111111111112',
    'too short' => '411111111111',
    'unknown type' => '9999999999999995',
    'empty' => '',
    'null' => null,
]);

it('checks the length of the CVC for the card type', function (string $cvc, string $type, bool $valid) {
    expect(CreditCardValidator::validCvc($cvc, $type))->toBe($valid);
})->with([
    ['123', CreditCardType::VISA, true],
    ['1234', CreditCardType::VISA, false],
    ['12', CreditCardType::VISA, false],
    ['123', CreditCardType::AMEX, true],
    ['1234', CreditCardType::AMEX, true],
    ['12a', CreditCardType::VISA, false],
    ['', CreditCardType::VISA, false],
    ['123', 'NOT A CARD', false],
]);

it('accepts a card until the end of its expiration month', function (string $now, bool $valid) {
    Carbon::setTestNow($now);

    expect(CreditCardValidator::validDate('2026', '6')['valid'])->toBe($valid);
})->with([
    ['2025-12-31', true],
    ['2026-05-31', true],
    ['2026-06-30 23:59:59', true],
    ['2026-07-01', false],
    ['2027-01-01', false],
]);

it('explains why a date is refused', function (string $year, string $month, string $message) {
    expect(CreditCardValidator::validDate($year, $month))->toBe(['valid' => false, 'message' => $message]);
})->with([
    ['2027', '0', 'The expiration month is invalid.'],
    ['2027', '13', 'The expiration month is invalid.'],
    ['27', '6', 'You must input a 4 digit year.'],
    ['2026', '5', 'Expiration date is invalid.'],
]);
