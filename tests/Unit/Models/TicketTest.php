<?php

use SonarSoftware\CustomerPortalFramework\Models\Ticket;

function ticketValues(array $overrides = []): array
{
    return $overrides + [
        'subject' => ' No internet ',
        'description' => ' It is down. ',
        'account_id' => '9',
        'inbound_email_account_id' => '2',
        'email_address' => 'pat@example.com',
    ];
}

it('stores a ticket', function () {
    $ticket = new Ticket(ticketValues([
        'ticket_id' => '11',
        'ticket_group_id' => '3',
        'user_id' => '4',
        'priority' => '1',
        'open' => false,
        'last_reply_incoming' => true,
    ]));

    expect($ticket->getSubject())->toBe('No internet')
        ->and($ticket->getDescription())->toBe('It is down.')
        ->and($ticket->getAccountID())->toBe(9)
        ->and($ticket->getInboundEmailAccountID())->toBe(2)
        ->and($ticket->getEmailAddress())->toBe('pat@example.com')
        ->and($ticket->getTicketID())->toBe(11)
        ->and($ticket->getTicketGroupID())->toBe(3)
        ->and($ticket->getUserID())->toBe(4)
        ->and($ticket->getPriority())->toBe(1)
        ->and($ticket->getOpen())->toBeFalse()
        ->and($ticket->getLastReplyIncoming())->toBeTrue();
});

it('is open with the lowest priority by default', function () {
    $ticket = new Ticket(ticketValues());

    expect($ticket->getOpen())->toBeTrue()
        ->and($ticket->getPriority())->toBe(4)
        ->and($ticket->getLastReplyIncoming())->toBeFalse()
        ->and($ticket->getTicketID())->toBeNull();
});

it('requires some fields', function (string $key) {
    expect(fn () => new Ticket(array_diff_key(ticketValues(), [$key => 0])))
        ->toThrow(InvalidArgumentException::class, "$key is a required key in the input array.");
})->with(['subject', 'account_id', 'inbound_email_account_id', 'email_address']);

it('leaves out wrong values from Sonar instead of failing', function () {
    $ticket = new Ticket(ticketValues(['email_address' => 'not an address', 'priority' => 9]));

    expect($ticket->getEmailAddress())->toBeNull()->and($ticket->getPriority())->toBe(4);
});

it('refuses wrong values in the setters', function (string $setter, mixed $value, string $message) {
    expect(fn () => (new Ticket(ticketValues()))->$setter($value))->toThrow(InvalidArgumentException::class, $message);
})->with([
    ['setSubject', ' ', 'Subject cannot be empty.'],
    ['setOpen', 'yes', 'yes must be true or false.'],
    ['setTicketID', 'x', 'Ticket ID must be numeric.'],
    ['setAccountID', 'x', 'Account ID must be numeric.'],
    ['setTicketGroupID', 'x', 'Ticket group ID must be numeric.'],
    ['setUserID', 'x', 'User ID must be numeric.'],
    ['setPriority', 5, 'Priority must be between 1 and 4'],
    ['setInboundEmailAccountID', 'x', 'Inbound email account ID must be numeric.'],
    ['setEmailAddress', 'x', 'x is not a valid email address.'],
    ['setLastReplyIncoming', 'yes', 'yes must be true or false.'],
]);
