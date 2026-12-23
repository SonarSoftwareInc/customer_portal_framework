<?php

use SonarSoftware\CustomerPortalFramework\Models\Contract;

it('stores a contract', function () {
    $contract = new Contract([
        'id' => 3,
        'contract_name' => 'Residential',
        'contract_text' => 'Terms',
        'contact_id' => 5,
        'term_in_months' => 12,
        'acceptance_datetime' => '2026-01-02T03:04:05Z',
        'expiration_date' => '2027-01-02',
        'custom_message' => ' Hello ',
        'signer_name' => ' Pat Doe ',
        'signer_ip' => '192.0.2.1',
        'unique_link_key' => 'abc123',
    ]);

    expect($contract->getId())->toBe(3)
        ->and($contract->getContractName())->toBe('Residential')
        ->and($contract->getContractText())->toBe('Terms')
        ->and($contract->getContactId())->toBe(5)
        ->and($contract->getTermInMonths())->toBe(12)
        ->and($contract->getAcceptanceDatetime())->toBe('2026-01-02 03:04:05')
        ->and($contract->getExpirationDate())->toBe('2027-01-02 00:00:00')
        ->and($contract->getCustomMessage())->toBe('Hello')
        ->and($contract->getSignerName())->toBe('Pat Doe')
        ->and($contract->getSignerIp())->toBe('192.0.2.1')
        ->and($contract->getUniqueLinkKey(null))->toBe('abc123')
        ->and($contract->generateSignatureLink())->toBe('https://sonar.invalid/contract_signing/abc123');
});

it('leaves out what an unsigned contract does not have', function (mixed $nothing) {
    $contract = new Contract([
        'id' => 3,
        'term_in_months' => $nothing,
        'acceptance_datetime' => $nothing,
        'expiration_date' => $nothing,
        'signer_ip' => $nothing,
    ]);

    expect($contract->getTermInMonths())->toBeNull()
        ->and($contract->getAcceptanceDatetime())->toBeNull()
        ->and($contract->getExpirationDate())->toBeNull()
        ->and($contract->getSignerIp())->toBeNull();
})->with(['null' => [null], 'empty' => ['']]);

it('ignores a field it does not know', function () {
    expect((new Contract(['id' => 3, 'added_by_sonar_later' => 'x']))->getId())->toBe(3);
});

it('refuses wrong values', function (array $values, string $message) {
    expect(fn () => new Contract($values))->toThrow(InvalidArgumentException::class, $message);
})->with([
    [['id' => '3'], 'ID must be an integer.'],
    [['id' => 0], 'ID must be 1 or greater.'],
    [['contact_id' => '3'], 'Contact ID must be an integer.'],
    [['contact_id' => 0], 'Contact ID must be 1 or greater.'],
    [['term_in_months' => '12'], 'Term in months be an integer.'],
    [['term_in_months' => -1], 'Term in months must be 1 or greater.'],
    [['signer_ip' => 'localhost'], 'localhost is not a valid IP address.'],
]);
