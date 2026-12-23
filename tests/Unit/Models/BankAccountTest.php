<?php

use SonarSoftware\CustomerPortalFramework\Models\BankAccount;

it('stores a bank account, keeping leading zeros', function () {
    $account = new BankAccount(bankAccountValues(['name' => ' Pat Doe ', 'type' => 'savings']));

    expect($account->getAccountNumber())->toBe('000123456789')
        ->and($account->getRoutingNumber())->toBe('011000015')
        ->and($account->getName())->toBe('Pat Doe')
        ->and($account->getType())->toBe('savings');
});

it('requires every field', function (string $key) {
    expect(fn () => new BankAccount(array_diff_key(bankAccountValues(), [$key => 0])))
        ->toThrow(InvalidArgumentException::class, "$key must be set.");
})->with(['account_number', 'routing_number', 'name', 'type']);

it('refuses wrong values', function (array $values, string $message) {
    expect(fn () => new BankAccount(bankAccountValues($values)))->toThrow(InvalidArgumentException::class, $message);
})->with([
    [['routing_number' => '12345678'], 'Routing number must be 9 digits.'],
    [['routing_number' => '12345678x'], 'routing_number must be numeric.'],
    [['account_number' => '12-34'], 'account_number must be numeric.'],
    [['type' => 'loan'], "type must be one of 'checking' or 'savings'"],
]);

it('refuses input that is not an array', function () {
    expect(fn () => new BankAccount('123'))->toThrow(InvalidArgumentException::class, 'Input must be an array.');
});
