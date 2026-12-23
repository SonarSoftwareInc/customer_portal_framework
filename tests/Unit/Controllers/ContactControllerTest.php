<?php

use SonarSoftware\CustomerPortalFramework\Controllers\ContactController;
use SonarSoftware\CustomerPortalFramework\Models\PhoneNumber;
use SonarSoftware\CustomerPortalFramework\Tests\Support\FakeSonar;

const SONAR_CONTACT = [
    'id' => 5,
    'name' => 'Pat Doe',
    'role' => 'Owner',
    'email_address' => 'pat@example.com',
    'phone_numbers' => ['work' => ['number' => '6085550100', 'extension' => '12']],
];

it('reads a contact', function () {
    $contacts = new ContactController();
    $sonar = new FakeSonar($contacts, FakeSonar::data(SONAR_CONTACT));

    $contact = $contacts->getContact('5', '9');

    expect($sonar->requests())->toBe(['GET /api/v1/accounts/9/contacts/5?page=1'])
        ->and($contact->getContactID())->toBe(5)
        ->and($contact->getAccountID())->toBe(9)
        ->and($contact->getPhoneNumber(PhoneNumber::WORK)->getNumber())->toBe('6085550100')
        ->and($contact->getPhoneNumber(PhoneNumber::WORK)->getExtension())->toBe('12');
});

it('reads a contact without phone numbers', function () {
    $contacts = new ContactController();
    new FakeSonar($contacts, FakeSonar::data(['phone_numbers' => []] + SONAR_CONTACT));

    expect($contacts->getContact(5, 9)->getPhoneNumbersFormatted())->toBe([]);
});

it('updates a contact and its password', function () {
    $contacts = new ContactController();
    $sonar = new FakeSonar($contacts, ...array_fill(0, 3, FakeSonar::data(SONAR_CONTACT)));

    $contact = $contacts->getContact(5, 9);
    $contacts->updateContact($contact);
    $contacts->updateContactPassword($contact, 'pw');

    expect(array_slice($sonar->requests(), 1))->toBe(array_fill(0, 2, 'PATCH /api/v1/accounts/9/contacts/5'))
        ->and($sonar->body(1))->toBe([
            'name' => 'Pat Doe',
            'email_address' => 'pat@example.com',
            'phone_numbers' => ['work' => ['number' => '6085550100', 'extension' => null]],
        ])
        ->and($sonar->body(2))->toBe(['password' => 'pw']);
});
