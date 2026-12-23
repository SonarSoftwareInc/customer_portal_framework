<?php

namespace SonarSoftware\CustomerPortalFramework\Controllers;

use Exception;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use SonarSoftware\CustomerPortalFramework\Exceptions\NoResponseException;
use SonarSoftware\CustomerPortalFramework\Helpers\CreditCardValidator;
use SonarSoftware\CustomerPortalFramework\Helpers\HttpHelper;
use SonarSoftware\CustomerPortalFramework\Models\BankAccount;
use SonarSoftware\CustomerPortalFramework\Models\CreditCard;
use SonarSoftware\CustomerPortalFramework\Models\TokenizedCreditCard;

class AccountBillingController
{
    private $httpHelper;

    /**
     * AccountAuthenticationController constructor.
     */
    public function __construct()
    {
        $this->httpHelper = new HttpHelper();
    }

    /*
     * GET functions
     */

    /**
     * Get a list of the invoices for the account (see https://sonar.software/apidoc/#api-Account_Invoices-GetAccountInvoices)
     * @param $accountID
     * @param int $page
     * @return mixed
     * @throws ApiException
     */
    public function getInvoices($accountID, $page = 1)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/invoices", $page);
    }

    public function getServices($accountID, $page = 1)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/services", $page);
    }

    /**
     * Returns an invoice as a base64 encoded string (see https://sonar.software/apidoc/index.html#api-Account_Invoices-GetInvoicePdf)
     * @param $accountID
     * @param $invoiceID
     * @return mixed
     * @throws ApiException
     */
    public function getInvoicePdf($accountID, $invoiceID)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/invoices/" . intval($invoiceID) . "/pdf");
    }

    /**
     * Get a list of invoices with remaining due for the account
     * @param $accountID
     * @return mixed
     * @throws ApiException
     */
    public function getInvoicesOutstanding($accountID)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/invoices/outstanding");
    }

    /**
     * Get a list of debits for the account (see https://sonar.software/apidoc/#api-Account_Transactions-GetAccountDebits)
     * @param $accountID
     * @param int $page
     * @return mixed
     * @throws ApiException
     */
    public function getDebits($accountID, $page = 1)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/transactions/debits", $page);
    }

    /**
     * Get a list of discounts for the account (see https://sonar.software/apidoc/#api-Account_Transactions-GetAccountDiscounts)
     * @param $accountID
     * @param int $page
     * @return mixed
     * @throws ApiException
     */
    public function getDiscounts($accountID, $page = 1)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/transactions/discounts", $page);
    }

    /**
     * Get a list of payments for the account (see https://sonar.software/apidoc/#api-Account_Transactions-GetAccountPayments)
     * @param $accountID
     * @param int $page
     * @return mixed
     * @throws ApiException
     */
    public function getPayments($accountID, $page = 1)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/transactions/payments", $page);
    }

    /**
     * Get billing details for the account (balance due, next recurring charge amount, and next bill date.) It is possible for next_bill_date to be null.
     * @param $accountID
     * @return mixed
     * @throws ApiException
     */
    public function getAccountBillingDetails($accountID)
    {
        return $this->httpHelper->get("accounts/" . intval($accountID) . "/billing_details");
    }

    /**
     * Deprecated: See 'getValidPaymentMethods'
     * Get a list of unexpired credit cards on the account (see https://sonar.software/apidoc/index.html#api-Account_Payment_Methods-GetAccountPaymentMethods). This does not return CreditCard objects, but just the raw API return. This is because the credit card objects
     * don't really match up - we can't access the credit card number, for example.
     * @param $accountID
     * @return array
     * @throws ApiException
     */
    public function getValidCreditCards($accountID)
    {
        $return = [];
        $result = $this->httpHelper->get("accounts/" . intval($accountID) . "/payment_methods");
        foreach ($result as $datum) {
            if ($datum->type != "credit card") {
                continue;
            }
            try {
                $expirationValidation = CreditCardValidator::validDate(
                    $datum->expiration_year,
                    $datum->expiration_month
                );
                if (!$expirationValidation['valid']) {
                    continue;
                }
            } catch (Exception $e) {
                continue;
            }

            $return[] = $datum;
        }
        return $return;
    }

    /**
     * Get a list of unexpired credit cards on the account (see https://sonar.software/apidoc/index.html#api-Account_Payment_Methods-GetAccountPaymentMethods). This does not return CreditCard objects, but just the raw API return. This is because the credit card objects
     * don't really match up - we can't access the credit card number, for example. Same thing with bank accounts.
     * @param $accountID
     * @return array
     * @throws ApiException
     */
    public function getValidPaymentMethods($accountID)
    {
        $return = [];
        $result = $this->httpHelper->get("accounts/" . intval($accountID) . "/payment_methods");
        foreach ($result as $datum) {
            if ($datum->type == "credit card") {
                try {
                    $expirationValidation = CreditCardValidator::validDate(
                        $datum->expiration_year,
                        $datum->expiration_month
                    );
                    if (!$expirationValidation['valid']) {
                        continue;
                    }
                } catch (Exception $e) {
                    continue;
                }
            }

            $return[] = $datum;
        }
        return $return;
    }

    /*
     * POST functions
     */

    /**
     * Make a one time payment with a credit card and, optionally, save it as
     * a future automatic payment method. This should not be used to pay with
     * an existing payment method.
     *
     * Note: Return type varies based on saveAndMakeAuto flag:
     * - saveAndMakeAuto=true: Returns response from /transactions/payments endpoint
     * - saveAndMakeAuto=false: Returns response from /transactions/one_time_credit_card_payment endpoint
     * On failure: Returns {success: false, message: string}, or throws a NoResponseException if the outcome is unknown
     *
     * @param $accountID - The account ID in Sonar
     * @param CreditCard $creditCard - A CreditCard object
     * @param $amount - The amount in the currency used in Sonar as a float
     * @param bool $saveAndMakeAuto - If this is true, save the card if it successfully runs
     * @param $payment_tracker_id - Optional tracker ID for the payment transaction
     * @return mixed
     */
    public function makeCreditCardPayment($accountID, CreditCard $creditCard, $amount, $saveAndMakeAuto = false, $payment_tracker_id = null)
    {
        if ($saveAndMakeAuto === true) {
            try {
                $cardResult = $this->createCreditCard($accountID, $creditCard, true);
                if (!isset($cardResult->id)) {
                    return (object)['success' => false, 'message' => 'Card creation failed'];
                }

                // Use the same payment endpoint as existing payment methods
                $result = $this->makePaymentUsingExistingPaymentMethod(
                    $accountID,
                    $cardResult->id,
                    $amount,
                    $payment_tracker_id
                );
                return $result;
            } catch (NoResponseException $e) {
                // The card may have been stored or charged, so this is not a failure. Say which request was unanswered.
                throw new NoResponseException(
                    (isset($cardResult->id))
                        ? "Card with autopay stored but payment outcome unknown: " . $e->getMessage()
                        : "Card with autopay storage outcome unknown, no payment attempted: " . $e->getMessage(),
                    $e->getCode(),
                    $e
                );
            } catch (Exception $e) {
                return (object)[
                    'success' => false,
                    'message' => (isset($cardResult->id))
                        ? "Card with autopay stored but payment failed: " . $e->getMessage()
                        : "Card with autopay storage failed: " . $e->getMessage(),
                ];
            }
        } else {
            $result = $this->httpHelper->post("/accounts/" . intval($accountID) . "/transactions/one_time_credit_card_payment", [
                'number' => $creditCard->getNumber(),
                'expiration_month' => $creditCard->getExpirationMonth(),
                'expiration_year' => $creditCard->getExpirationYear(),
                'amount' => trim($amount),
                'name_on_account' => $creditCard->getName(),
                'line1' => $creditCard->getLine1(),
                'city' => $creditCard->getCity(),
                'state' => $creditCard->getState(),
                'zip' => $creditCard->getZip(),
                'country' => $creditCard->getCountry(),
                'cvc' => $creditCard->getCvc(),
                'payment_tracker_id' => $payment_tracker_id,
                'email_payment_receipt' => true,
            ], HttpHelper::PAYMENT_TIMEOUT);
            return $result;
        }
    }

    /**
     * Make a payment with a tokenized card (see https://sonar.software/apidoc/index.html#api-Account_Transactions-PostAccountOneTimeTokenizedCreditCardPayment)
     * @param $accountID
     * @param TokenizedCreditCard $creditCard
     * @param $amount
     * @param bool $saveAndMakeAuto - If true, saves the card before charging; if false, charges one-time only
     * @param $payment_tracker_id
     * @return mixed
     * @throws ApiException
     */
    public function makeTokenizedCreditCardPayment(
        $accountID,
        TokenizedCreditCard $creditCard,
        $amount,
        $saveAndMakeAuto = false,
        $payment_tracker_id = null
    )
    {
        if ($saveAndMakeAuto === true) {
            try {
                $cardResult = $this->createTokenizedCreditCard($accountID, $creditCard, true);
                if (!isset($cardResult->id)) {
                    return (object)['success' => false, 'message' => 'Card creation failed'];
                }

                $result = $this->makePaymentUsingExistingPaymentMethod(
                    $accountID,
                    $cardResult->id,
                    $amount,
                    $payment_tracker_id
                );
                return $result;
            } catch (NoResponseException $e) {
                // The card may have been stored or charged, so this is not a failure. Say which request was unanswered.
                throw new NoResponseException(
                    (isset($cardResult->id))
                        ? "Card with autopay stored but payment outcome unknown: " . $e->getMessage()
                        : "Card with autopay storage outcome unknown, no payment attempted: " . $e->getMessage(),
                    $e->getCode(),
                    $e
                );
            } catch (Exception $e) {
                return (object)[
                    'success' => false,
                    'message' => (isset($cardResult->id))
                        ? "Card with autopay stored but payment failed: " . $e->getMessage()
                        : "Card with autopay storage failed: " . $e->getMessage(),
                ];
            }
        } else {
            $result = $this->httpHelper->post(
                "/accounts/" . intval($accountID) . "/transactions/one_time_tokenized_credit_card_payment",
                [
                    'customer_profile_id' => $creditCard->getCustomerId(),
                    'credit_card_type' => strtoupper($creditCard->getCardType()),
                    'name_on_card' => $creditCard->getName(),
                    'token' => $creditCard->getToken(),
                    'expiration_month' => $creditCard->getExpirationMonth(),
                    'expiration_year' => $creditCard->getExpirationYear(),
                    'masked_number' => $creditCard->getIdentifier(),
                    'line1' => $creditCard->getLine1(),
                    'city' => $creditCard->getCity(),
                    'state' => $creditCard->getState(),
                    'zip' => $creditCard->getZip(),
                    'country' => $creditCard->getCountry(),
                    'amount' => trim($amount),
                    'payment_tracker_id' => $payment_tracker_id,
                    'email_payment_receipt' => true,
                ],
                HttpHelper::PAYMENT_TIMEOUT
            );
            return $result;
        }
    }

    /**
     * Make a payment using an existing payment method ID (see https://sonar.software/apidoc/index.html#api-Account_Transactions-PostAccountPayment)
     * @param $accountID
     * @param $paymentMethodID
     * @param $amount
     * @return mixed
     * @throws ApiException
     */
    public function makePaymentUsingExistingPaymentMethod($accountID, $paymentMethodID, $amount, $payment_tracker_id = null)
    {
        return $this->httpHelper->post("/accounts/" . intval($accountID) . "/transactions/payments", [
            'payment_method_id' => intval($paymentMethodID),
            'amount' => trim($amount),
            'auto_apply' => true,
            'payment_tracker_id' => $payment_tracker_id,
            'email_payment_receipt' => true,
        ], HttpHelper::PAYMENT_TIMEOUT);
    }

    /**
     * Add a new credit card to a customer account (see https://sonar.software/apidoc/#api-Account_Payment_Methods-PostAccountPaymentMethod)
     * @param $accountID
     * @param CreditCard $creditCard
     * @param bool $auto - Whether or not the card is set for auto pay
     * @return mixed
     * @throws ApiException
     */
    public function createCreditCard($accountID, CreditCard $creditCard, $auto = true)
    {
        return $this->httpHelper->post("/accounts/" . intval($accountID) . "/payment_methods", [
            'type' => 'credit card',
            'account_number' => $creditCard->getNumber(),
            'expiration_month' => $creditCard->getExpirationMonth(),
            'expiration_year' => $creditCard->getExpirationYear(),
            'name_on_account' => $creditCard->getName(),
            'line1' => $creditCard->getLine1(),
            'city' => $creditCard->getCity(),
            'state' => $creditCard->getState(),
            'zip' => $creditCard->getZip(),
            'country' => $creditCard->getCountry(),
            'cvc' => $creditCard->getCvc(),
            'auto' => (bool)$auto,
        ], HttpHelper::PAYMENT_TIMEOUT);
    }

    /**
     * Add a new tokenized credit card to a customer account
     *
     * @param $accountID
     * @param TokenizedCreditCard $creditCard
     * @param bool $auto - Whether or not the card is set for auto pay
     * @return mixed
     * @throws ApiException
     */
    public function createTokenizedCreditCard($accountID, TokenizedCreditCard $creditCard, $auto = true)
    {
        return $this->httpHelper->post("/accounts/" . intval($accountID) . "/tokenized_payment_method", [
            'payment_processor_customer_profile_id' => $creditCard->getCustomerId(),
            'token' => $creditCard->getToken(),
            'type' => 'credit card',
            'identifier' => $creditCard->getIdentifier(),
            'expiration_month' => $creditCard->getExpirationMonth(),
            'expiration_year' => $creditCard->getExpirationYear(),
            'auto' => (bool)$auto,
            'line1' => $creditCard->getLine1(),
            'city' => $creditCard->getCity(),
            'state' => $creditCard->getState(),
            'zip' => $creditCard->getZip(),
            'country' => $creditCard->getCountry(),
            'name_on_account' => $creditCard->getName(),
            'card_type' => $creditCard->getCardType(),
        ], HttpHelper::PAYMENT_TIMEOUT);
    }

    /**
     * Add a new bank account to a customer account (see (see https://sonar.software/apidoc/#api-Account_Payment_Methods-PostAccountPaymentMethod)
     * @param $accountID
     * @param BankAccount $bankAccount
     * @param bool $auto
     * @param array $address
     * @return mixed
     * @throws ApiException
     */
    public function createBankAccount($accountID, BankAccount $bankAccount, $auto = true, $address = [])
    {
        return $this->httpHelper->post("/accounts/" . intval($accountID) . "/payment_methods", [
            'type' => 'bank account',
            'account_number' => $bankAccount->getAccountNumber(),
            'routing_number' => $bankAccount->getRoutingNumber(),
            'name_on_account' => $bankAccount->getName(),
            'account_type' => $bankAccount->getType(),
            'auto' => (bool)$auto,
            'line1' => isset($address['line1']) ? $address['line1'] : null,
            'city' => isset($address['city']) ? $address['city'] : null,
            'state' => isset($address['state']) ? $address['state'] : null,
            'zip' => isset($address['zip']) ? $address['zip'] : null,
            'country' => isset($address['country']) ? $address['country'] : null,
        ], HttpHelper::PAYMENT_TIMEOUT);
    }

    /**
     * Store an externally made PayPal payment into Sonar. The payment must have been run using the same API credentials as configured in Sonar, and
     * you must have PayPal enabled in Sonar (see https://sonar.software/apidoc/#api-Account_Transactions-PostExternalPayPal)
     * @param $accountID
     * @param $amount
     * @param $transactionID
     * @return mixed
     * @throws ApiException
     */
    public function storePayPalPayment($accountID, $amount, $transactionID)
    {
        return $this->httpHelper->post("/accounts/" . intval($accountID) . "/transactions/paypal_payments", [
            'amount' => number_format($amount, 2, ".", ""),
            'transaction_id' => trim($transactionID),
            'email_payment_receipt' => true,
        ], HttpHelper::PAYMENT_TIMEOUT);
    }

    /*
     * PATCH functions
     */

    /**
     * Set the 'auto' state on a payment method (see https://sonar.software/apidoc/#api-Account_Payment_Methods-PatchAccountPaymentMethod)
     * @param $accountID
     * @param $paymentMethodID
     * @param $auto
     * @return mixed
     * @throws ApiException
     */
    public function setAutoOnPaymentMethod($accountID, $paymentMethodID, $auto)
    {
        return $this->httpHelper->patch("/accounts/" . intval($accountID) . "/payment_methods/" . intval($paymentMethodID) . "/toggle_auto", [
            'auto' => (boolean)$auto
        ]);
    }

    /*
     * DELETE functions
     */

    /**
     * Delete a payment method (see https://sonar.software/apidoc/#api-Account_Payment_Methods-DeleteAccountPaymentMethod)
     * @param $accountID
     * @param $paymentMethodID
     * @return mixed
     * @throws ApiException
     */
    public function deletePaymentMethodByID($accountID, $paymentMethodID)
    {
        return $this->httpHelper->delete("/accounts/" . intval($accountID) . "/payment_methods/" . intval($paymentMethodID));
    }
}
