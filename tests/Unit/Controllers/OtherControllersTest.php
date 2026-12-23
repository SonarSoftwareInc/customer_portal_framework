<?php

use SonarSoftware\CustomerPortalFramework\Controllers\AccountController;
use SonarSoftware\CustomerPortalFramework\Controllers\ContractController;
use SonarSoftware\CustomerPortalFramework\Controllers\DataUsageController;
use SonarSoftware\CustomerPortalFramework\Controllers\SystemController;
use SonarSoftware\CustomerPortalFramework\Tests\Support\FakeSonar;

it('reads data', function (string $class, string $method, array $arguments, string $path) {
    $controller = new $class();
    $sonar = new FakeSonar($controller, FakeSonar::data(['id' => 1]));

    expect($controller->$method(...$arguments))->toEqual((object)['id' => 1])
        ->and($sonar->requests())->toBe(["GET /api/v1/$path"]);
})->with([
    [AccountController::class, 'getAccountDetails', ['9'], 'accounts/9?page=1'],
    [AccountController::class, 'getEnabledCreditCardProcessor', ['9'], 'accounts/credit_card_processors/9/enabled?page=1'],
    [SystemController::class, 'getService', ['4', 2], 'system/services/4?page=2'],
    [DataUsageController::class, 'getAggregatedDataUsage', ['9'], 'accounts/9/data_usage_histories?page=1'],
    [DataUsageController::class, 'getUsageBasedBillingPolicyDetails', ['9'], 'accounts/9/usage_based_billing_policy_details?page=1'],
]);

it('reads the data usage of the last days', function () {
    $usage = new DataUsageController();
    $sonar = new FakeSonar($usage, FakeSonar::data([]));

    $usage->getGranularUsage(9, '2');

    $now = strtotime('2026-06-15 12:00:00 UTC');
    expect($sonar->requests())->toBe(['GET /api/v1/accounts/9/granular_data_usage/' . ($now - 2 * 86400) . "/$now?page=1"]);
});

it('buys a top off', function () {
    $usage = new DataUsageController();
    $sonar = new FakeSonar($usage, FakeSonar::data([]), FakeSonar::data([]));

    $usage->purchaseTopOff(9);
    $usage->purchaseTopOff(9, '3');

    expect($sonar->requests())->toBe(array_fill(0, 2, 'POST /api/v1/accounts/9/top_off'))
        ->and($sonar->body(0))->toBe(['quantity' => 1])
        ->and($sonar->body(1))->toBe(['quantity' => 3]);
});

it('reads contracts', function () {
    $contracts = new ContractController();
    $sonar = new FakeSonar(
        $contracts,
        FakeSonar::data([['id' => 3], ['id' => 4]]),
        FakeSonar::data(['id' => 3]),
        FakeSonar::data(['base64' => 'UERG'])
    );

    expect(array_map(fn ($contract) => $contract->getId(), $contracts->getContracts(9, 2)))->toBe([3, 4])
        ->and($contracts->getContract(9, 3)->getId())->toBe(3)
        ->and($contracts->getSignedContractAsBase64(9, 3))->toBe('UERG')
        ->and($sonar->requests())->toBe([
            'GET /api/v1/accounts/9/contracts?page=2',
            'GET /api/v1/accounts/9/contracts/3?page=1',
            'GET /api/v1/accounts/9/contracts/3/base64?page=1',
        ]);
});
