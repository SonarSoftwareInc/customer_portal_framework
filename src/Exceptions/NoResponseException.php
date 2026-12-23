<?php

namespace SonarSoftware\CustomerPortalFramework\Exceptions;

/**
 * The request was sent to Sonar, but its outcome is unknown: it timed out, the connection dropped, or the answer was a
 * 5xx error or a success that could not be read.
 *
 * Sonar may still have processed it. After a payment, do not tell the customer that it failed or to try again.
 *
 * Class NoResponseException
 * @package SonarSoftware\CustomerPortalFramework\Exceptions
 */
class NoResponseException extends ApiException
{
}
