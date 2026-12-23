<?php

use SonarSoftware\CustomerPortalFramework\Controllers\AccountTicketController;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use SonarSoftware\CustomerPortalFramework\Models\Ticket;
use SonarSoftware\CustomerPortalFramework\Tests\Support\FakeSonar;

function ticket(): Ticket
{
    return new Ticket([
        'ticket_id' => 11,
        'subject' => 'No internet',
        'description' => 'It is down.',
        'account_id' => 9,
        'inbound_email_account_id' => 2,
        'email_address' => 'pat@example.com',
        'ticket_group_id' => 3,
        'priority' => 1,
    ]);
}

it('lists only the public tickets', function () {
    $ticket = [
        'id' => 11,
        'type' => 'public',
        'subject' => 'No internet',
        'ticket_group_id' => 3,
        'user_id' => null,
        'assignee_id' => 9,
        'priority' => 1,
        'open' => false,
        'inbound_email_account_id' => 2,
        'email_address' => 'pat@example.com',
        'last_reply_incoming' => true,
    ];
    $tickets = new AccountTicketController();
    $sonar = new FakeSonar($tickets, FakeSonar::data([['id' => 12, 'type' => 'internal'] + $ticket, $ticket]));

    $result = $tickets->getTickets(9, 2);

    expect($sonar->requests())->toBe(['GET /api/v1/accounts/9/tickets?page=2'])
        ->and($result)->toHaveCount(1)
        ->and($result[0]->getTicketID())->toBe(11)
        ->and($result[0]->getAccountID())->toBe(9)
        ->and($result[0]->getOpen())->toBeFalse()
        ->and($result[0]->getLastReplyIncoming())->toBeTrue();
});

it('lists the replies to a ticket', function () {
    $tickets = new AccountTicketController();
    $sonar = new FakeSonar($tickets, FakeSonar::data([['id' => 1]]));

    expect($tickets->getReplies(ticket(), 2))->toEqual([(object)['id' => 1]])
        ->and($sonar->requests())->toBe(['GET /api/v1/tickets/11/ticket_replies?page=2']);
});

it('creates a ticket with its description as the first reply', function () {
    $tickets = new AccountTicketController();
    $sonar = new FakeSonar($tickets, FakeSonar::data(['id' => 20]), FakeSonar::data(['id' => 1]));

    expect($tickets->createTicket(ticket(), 'Pat Doe', 'pat@example.com')->id)->toBe(20)
        ->and($sonar->requests())->toBe(['POST /api/v1/tickets', 'POST /api/v1/tickets/20/ticket_replies'])
        ->and($sonar->body(0))->toEqual([
            'subject' => 'No internet',
            'type' => 'public',
            'inbound_email_account_id' => 2,
            'ticket_group_id' => 3,
            'user_id' => null,
            'assignee' => 'accounts',
            'assignee_id' => 9,
            'email_address' => 'pat@example.com',
            'priority' => 1,
            'comment' => 'Created via the customer portal framework.',
        ])
        ->and($sonar->body(1))->toBe([
            'text' => 'It is down.',
            'incoming' => true,
            'author' => 'Pat Doe',
            'author_email' => 'pat@example.com',
        ]);
});

it('reopens a ticket and replies to it', function () {
    $tickets = new AccountTicketController();
    $sonar = new FakeSonar($tickets, FakeSonar::data([]), FakeSonar::data(['id' => 1]));

    expect($tickets->postReply(ticket(), 'Still down.', 'Pat Doe', 'pat@example.com')->id)->toBe(1)
        ->and($sonar->requests())->toBe(['PATCH /api/v1/tickets/11', 'POST /api/v1/tickets/11/ticket_replies'])
        ->and($sonar->body(0))->toBe(['open' => true])
        ->and($sonar->body(1)['text'])->toBe('Still down.');
});

it('replies even when the ticket cannot be reopened', function () {
    $tickets = new AccountTicketController();
    new FakeSonar($tickets, FakeSonar::error(422, 'No.'), FakeSonar::data(['id' => 1]));

    expect($tickets->postReply(ticket(), 'Still down.', 'Pat Doe', 'pat@example.com')->id)->toBe(1);
});

it('says so when the reply is refused', function () {
    $tickets = new AccountTicketController();
    new FakeSonar($tickets, FakeSonar::data([]), FakeSonar::error(422, 'Too long.'));

    expect(fn () => $tickets->postReply(ticket(), 'Still down.', 'Pat Doe', 'pat@example.com'))
        ->toThrow(ApiException::class, 'Too long.');
});

it('sends nothing when the author has no valid email address', function (string $method, array $arguments) {
    $tickets = new AccountTicketController();
    $sonar = new FakeSonar($tickets);

    expect(fn () => $tickets->$method(ticket(), ...$arguments))
        ->toThrow(InvalidArgumentException::class, 'pat is not a valid email address.')
        ->and($sonar->requests())->toBe([]);
})->with([
    ['createTicket', ['Pat Doe', 'pat']],
    ['postReply', ['Still down.', 'Pat Doe', 'pat']],
]);
