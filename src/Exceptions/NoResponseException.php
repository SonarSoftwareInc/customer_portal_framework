<?php

namespace SonarSoftware\CustomerPortalFramework\Exceptions;

/**
 * The request was sent to Sonar, but no complete response came back: it timed out or the connection dropped.
 *
 * Sonar may still have processed it. After a payment, do not tell the customer that it failed or to try again.
 *
 * Class NoResponseException
 * @package SonarSoftware\CustomerPortalFramework\Exceptions
 */
class NoResponseException extends ApiException
{
}
