<?php

use Carbon\Carbon;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use SonarSoftware\CustomerPortalFramework\Models\BankAccount;
use SonarSoftware\CustomerPortalFramework\Models\CreditCard;
use SonarSoftware\CustomerPortalFramework\Models\TokenizedCreditCard;

// Card expiry depends on today's date.
pest()->beforeEach(fn () => Carbon::setTestNow('2026-06-15 12:00:00 UTC'))
    ->afterEach(fn () => Carbon::setTestNow())
    ->in('Unit');

/** Input for a CreditCard, as the portal passes it. */
function cardValues(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Pat Doe',
        'number' => '4111 1111 1111 1111',
        'expiration_month' => 7,
        'expiration_year' => '2027',
        'line1' => '1 Main St',
        'city' => 'Madison',
        'state' => 'WI',
        'zip' => '53703',
        'country' => 'US',
        'cvc' => '123',
    ];
}

/** Input for a TokenizedCreditCard, as the portal passes it. */
function tokenizedCardValues(array $overrides = []): array
{
    return $overrides + [
        'token' => 'tok_1',
        'customer_id' => 'cus_1',
        'identifier' => '1111',
        'card_type' => 'visa',
        'name' => 'Pat Doe',
        'expiration_month' => 7,
        'expiration_year' => '2027',
        'line1' => '1 Main St',
        'city' => 'Madison',
        'state' => 'WI',
        'zip' => '53703',
        'country' => 'US',
    ];
}

function creditCard(): CreditCard
{
    return new CreditCard(cardValues());
}

function tokenizedCard(): TokenizedCreditCard
{
    return new TokenizedCreditCard(tokenizedCardValues());
}

function bankAccountValues(array $overrides = []): array
{
    return $overrides + [
        'account_number' => '000123456789',
        'routing_number' => '011000015',
        'name' => 'Pat Doe',
        'type' => 'checking',
    ];
}

function bankAccount(): BankAccount
{
    return new BankAccount(bankAccountValues());
}

/** A timeout after the request was sent, so Sonar may have processed it. */
function timeout(): ConnectException
{
    return new ConnectException('Timed out', new Request('POST', '/'), null, ['errno' => 28, 'pretransfer_time' => 0.1]);
}

/** A connection that was never made, so Sonar cannot have processed anything. */
function connectionRefused(): ConnectException
{
    return new ConnectException('Refused', new Request('POST', '/'), null, ['errno' => 7, 'pretransfer_time' => 0.0]);
}
