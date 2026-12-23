<?php

use SonarSoftware\CustomerPortalFramework\Helpers\StringFormatter;

it('keys the subdivisions of the US, Canada and the UK by code', function (string $country, string $code, string $name) {
    expect(subdivisions($country))->toHaveKey($code, $name);
})->with([
    ['US', 'WI', 'Wisconsin'],
    ['CA', 'ON', 'Ontario'],
    ['GB', 'ABE', 'Aberdeen City'],
]);

it('keys the subdivisions of any other country by name', function () {
    expect(subdivisions('AD'))->toHaveKey('Canillo', 'Canillo')->not->toHaveKey('02');
});

it('knows every country it lists', function () {
    foreach (array_keys(countries()) as $country) {
        expect(subdivisions($country))->toBeArray();
    }
});

it('has no subdivisions for a country that has none', function () {
    expect(subdivisions('GU'))->toBe([]);
});

it('refuses an unknown country', function () {
    expect(fn () => subdivisions('XX'))->toThrow(InvalidArgumentException::class, 'XX is not a valid country code.');
});

it('keeps only digits', function (mixed $input, string $expected) {
    expect(strip_non_numeric($input))->toBe($expected);
})->with([
    ['(608) 555-0100', '6085550100'],
    ['abc', ''],
    [null, ''],
    [42, '42'],
]);

it('converts keys to camel case', function (string $input, string $expected) {
    expect(StringFormatter::camelCase($input))->toBe($expected);
})->with([
    ['inbound_email_account_id', 'inboundEmailAccountId'],
    ['Already Spaced-out', 'alreadySpacedOut'],
    ['id', 'id'],
]);

it('leaves the characters it is told to keep', function () {
    expect(StringFormatter::camelCase('a_b.c', ['.']))->toBe('aB.c');
});
