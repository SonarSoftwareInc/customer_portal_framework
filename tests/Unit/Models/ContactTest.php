<?php

use SonarSoftware\CustomerPortalFramework\Models\Contact;
use SonarSoftware\CustomerPortalFramework\Models\PhoneNumber;

function contactValues(array $overrides = []): array
{
    return $overrides + [
        'contact_id' => '5',
        'account_id' => 9,
        'name' => 'Pat Doe',
        'role' => 'Owner',
        'email_address' => 'pat@example.com',
        'phone_numbers' => [new PhoneNumber(['number' => '6085550100', 'type' => PhoneNumber::MOBILE])],
    ];
}

it('stores a contact', function () {
    $contact = new Contact(contactValues());

    expect($contact->getContactID())->toBe(5)
        ->and($contact->getAccountID())->toBe(9)
        ->and($contact->getName())->toBe('Pat Doe')
        ->and($contact->getRole())->toBe('Owner')
        ->and($contact->getEmailAddress())->toBe('pat@example.com')
        ->and($contact->getPhoneNumber(PhoneNumber::MOBILE)->getNumber())->toBe('6085550100')
        ->and($contact->getPhoneNumbers())->toHaveKeys(['home', 'mobile', 'work', 'fax']);
});

it('formats only the phone numbers that are set', function () {
    expect((new Contact(contactValues()))->getPhoneNumbersFormatted())
        ->toBe(['mobile' => ['number' => '6085550100', 'extension' => null]]);
});

it('allows a contact without an email address', function () {
    expect((new Contact(contactValues(['email_address' => null])))->getEmailAddress())->toBeNull();
});

it('requires every field', function (string $key) {
    expect(fn () => new Contact(array_diff_key(contactValues(), [$key => 0])))
        ->toThrow(InvalidArgumentException::class, "$key is a required key in the input array.");
})->with(['contact_id', 'account_id', 'name', 'role', 'email_address', 'phone_numbers']);

it('refuses wrong values', function (array $values, string $message) {
    expect(fn () => new Contact(contactValues($values)))->toThrow(InvalidArgumentException::class, $message);
})->with([
    [['contact_id' => ''], 'You must supply a contact ID.'],
    [['contact_id' => 'x'], 'Contact ID must be numeric.'],
    [['account_id' => ' '], 'You must supply an account ID.'],
    [['account_id' => 'x'], 'Account ID must be numeric.'],
    [['name' => ' '], 'You must supply a name.'],
    [['email_address' => 'pat'], 'pat is not a valid email address.'],
    [['phone_numbers' => '608'], 'The phone_numbers value must be an array.'],
]);

it('refuses an unknown phone number type', function () {
    expect(fn () => (new Contact(contactValues()))->getPhoneNumber('pager'))
        ->toThrow(InvalidArgumentException::class, 'pager is not a valid phone number type.');
});

it('changes a phone number', function () {
    $number = new PhoneNumber(['number' => '1', 'type' => PhoneNumber::HOME, 'extension' => '2']);
    $number->setNumber('6085550199');
    $number->setType(PhoneNumber::WORK);
    $number->setExtension(' 3 ');

    expect($number->getNumber())->toBe('6085550199')
        ->and($number->getType())->toBe('work')
        ->and($number->getExtension())->toBe('3');
});

it('sends the extension of a phone number, or null without one', function (array $extension, ?string $sent) {
    $work = new PhoneNumber(['number' => '6085550100', 'type' => PhoneNumber::WORK] + $extension);
    // As the portal does when a customer saves their profile.
    $work->setNumber('6085550111');

    expect((new Contact(['phone_numbers' => [$work]] + contactValues()))->getPhoneNumbersFormatted())
        ->toBe(['work' => ['number' => '6085550111', 'extension' => $sent]]);
})->with([
    'an extension' => [['extension' => '12'], '12'],
    'zero' => [['extension' => '0'], '0'],
    'null' => [['extension' => null], null],
    'not given' => [[], null],
]);

it('allows a phone number without a number or an extension', function () {
    $number = new PhoneNumber(['number' => null, 'type' => PhoneNumber::HOME, 'extension' => null]);
    expect($number->getNumber())->toBe('')->and($number->getExtension())->toBe('');

    $number->setNumber(null);
    $number->setExtension(null);
    expect($number->getNumber())->toBe('')->and($number->getExtension())->toBe('');
});

it('refuses a wrong phone number or type', function (Closure $change, string $message) {
    $number = new PhoneNumber(['number' => '1', 'type' => PhoneNumber::HOME]);

    expect(fn () => $change($number))->toThrow(InvalidArgumentException::class, $message);
})->with([
    [fn (PhoneNumber $number) => $number->setNumber('call me'), 'Number is not numeric.'],
    [fn (PhoneNumber $number) => $number->setType('pager'), 'Type is not a valid type.'],
]);

it('requires a number and a type', function (string $key) {
    expect(fn () => new PhoneNumber(array_diff_key(['number' => '1', 'type' => 'home'], [$key => 0])))
        ->toThrow(InvalidArgumentException::class, "$key is a required key in the input array.");
})->with(['number', 'type']);
