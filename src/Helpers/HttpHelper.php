<?php

namespace SonarSoftware\CustomerPortalFramework\Helpers;

use Dotenv\Dotenv;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use Psr\Http\Message\ResponseInterface;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use SonarSoftware\CustomerPortalFramework\Exceptions\NoResponseException;

class HttpHelper
{
    /** Seconds to wait for a connection to Sonar. */
    const CONNECT_TIMEOUT = 5;

    /** Seconds a whole request may take, including the connection. */
    const TIMEOUT = 20;

    /**
     * The same, for requests where Sonar may wait on a payment processor. Sonar gives some processors 90 seconds, so
     * this is longer: giving up first would leave the customer not knowing about a payment that went through.
     */
    const PAYMENT_TIMEOUT = 100;

    private $guzzle;

    /**
     * HttpHelper constructor.
     */
    public function __construct()
    {
        $this->guzzle = new Client([
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'timeout' => self::TIMEOUT,
        ]);
        // "Unsafe" makes the settings visible to getenv(), which this framework reads them with.
        //This is to maintain backwards compatibility with the old file location.
        if (file_exists(__DIR__ . '/../../../../../.env')) {
            $dotenv = Dotenv::createUnsafeImmutable(__DIR__ . '/../../../../../');
        } else if (file_exists(__DIR__ . '/../.env')) {
            $dotenv = Dotenv::createUnsafeImmutable(__DIR__ . '/../');
        } else {
            //Just skip loading if no .env is present.
            return;
        }

        $dotenv->load();
        $dotenv->required([
            'API_USERNAME',
            'API_PASSWORD',
            'SONAR_URL',
        ])->notEmpty();
    }

    /**
     * @param $endpoint
     * @param $array - Array of data to be JSON encoded
     * @param int $timeout - Seconds the request may take
     * @return mixed
     * @throws ApiException
     */
    public function post($endpoint, $array, $timeout = self::TIMEOUT)
    {
        try {
            $response = $this->guzzle->post($this->cleanEndpoint($endpoint), [
                'headers' => [
                    'Content-Type' => 'application/json; charset=utf-8',
                ],
                'auth' => [
                    getenv("API_USERNAME"),
                    getenv("API_PASSWORD"),
                ],
                'json' => $array,
                'timeout' => $timeout,
            ]);
        }
        catch (TransferException $e)
        {
            throw $this->toApiException($e);
        }

        return $this->readData($response);
    }

    /**
     * @param $endpoint
     * @param int $page
     * @return mixed
     * @throws ApiException
     */
    public function get($endpoint, $page = 1)
    {
        $page = intval($page);
        try {
            $response = $this->guzzle->get($this->cleanEndpoint($endpoint) . "?page=$page", [
                'auth' => [
                    getenv("API_USERNAME"),
                    getenv("API_PASSWORD"),
                ],
            ]);
        }
        catch (TransferException $e)
        {
            throw $this->toApiException($e);
        }

        return $this->readData($response);
    }

    /**
     * Fetch every page of a paginated GET endpoint and return the combined data.
     *
     * @param $endpoint
     * @return array
     * @throws ApiException
     */
    public function getAll($endpoint)
    {
        $results = [];
        $page = 1;
        do {
            $pageResults = $this->get($endpoint, $page);
            foreach ($pageResults as $pageResult) {
                $results[] = $pageResult;
            }
            $page++;
        } while (!empty($pageResults));

        return $results;
    }

    /**
     * @param $endpoint
     * @param $array - Array of data to be JSON encoded
     * @return mixed
     * @throws ApiException
     */
    public function patch($endpoint, $array)
    {
        try {
            $response = $this->guzzle->patch($this->cleanEndpoint($endpoint), [
                'headers' => [
                    'Content-Type' => 'application/json; charset=utf-8',
                ],
                'auth' => [
                    getenv("API_USERNAME"),
                    getenv("API_PASSWORD"),
                ],
                'json' => $array
            ]);
        }
        catch (TransferException $e)
        {
            throw $this->toApiException($e);
        }

        return $this->readData($response);
    }

    /**
     * @param $endpoint
     * @return mixed
     * @throws ApiException
     */
    public function delete($endpoint)
    {
        try {
            $response = $this->guzzle->delete($this->cleanEndpoint($endpoint), [
                'headers' => [
                    'Content-Type' => 'application/json; charset=utf-8',
                ],
                'auth' => [
                    getenv("API_USERNAME"),
                    getenv("API_PASSWORD"),
                ],
            ]);
        }
        catch (TransferException $e)
        {
            throw $this->toApiException($e);
        }

        return $this->readData($response);
    }

    /**
     * Get the data out of a successful response.
     *
     * Sonar always sends a JSON document with a data property. Without one, the
     * request may have been processed but its result is lost.
     *
     * @param ResponseInterface $response
     * @return mixed
     * @throws NoResponseException
     */
    private function readData(ResponseInterface $response)
    {
        $body = json_decode((string)$response->getBody());
        if (!is_object($body) || !property_exists($body, "data"))
        {
            throw new NoResponseException("The Sonar API returned an unexpected response (HTTP " . $response->getStatusCode() . ").");
        }

        return $body->data;
    }

    /**
     * Remove leading or trailing forward slashes from the endpoint.
     * @param $endpoint
     * @return string
     */
    private function cleanEndpoint($endpoint)
    {
        $endpoint = ltrim($endpoint,"/");
        $endpoint = rtrim($endpoint,"/");
        return getenv('SONAR_URL') . "/api/v1/" . $endpoint;
    }

    /**
     * Turn any failed request into an ApiException.
     *
     * A connection failure or a timeout has no response at all, and a response
     * that did not come from Sonar itself (a proxy's error page, for example)
     * is not the JSON error document Sonar sends. Neither can be read for an
     * error message, so each gets a message of its own.
     *
     * A request that was sent but not fully answered, or that was answered with
     * a 5xx, gets its own exception, because Sonar may have processed it.
     *
     * @param TransferException $e
     * @return ApiException
     */
    private function toApiException(TransferException $e)
    {
        $context = method_exists($e, 'getHandlerContext') ? $e->getHandlerContext() : [];
        // curl sets errno when a transfer breaks off, and pretransfer_time once it is ready to send the request.
        if (!empty($context['errno']) && !empty($context['pretransfer_time']))
        {
            return new NoResponseException("The Sonar API did not respond. The request may still have been processed.");
        }

        $response = $e instanceof RequestException ? $e->getResponse() : null;
        if ($response === null)
        {
            return new ApiException("The Sonar API could not be reached.");
        }

        // A 5xx can come from a proxy that lost Sonar mid-request, or from Sonar failing after it charged a card.
        $exceptionClass = $response->getStatusCode() >= 500 ? NoResponseException::class : ApiException::class;

        $decoded = json_decode((string)$response->getBody());
        if (!is_object($decoded) || !property_exists($decoded, "error") || !is_object($decoded->error) || !property_exists($decoded->error, "message"))
        {
            return new $exceptionClass("The Sonar API returned an unexpected response (HTTP " . $response->getStatusCode() . ").");
        }

        return new $exceptionClass((string)$this->transformErrorToMessage($decoded));
    }

    /**
     * Transform a JSON error response into a string message
     * @param $jsonDecodedObject
     * @return null|string
     */
    private function transformErrorToMessage($jsonDecodedObject)
    {
        if (property_exists($jsonDecodedObject,"error"))
        {
            $message = $jsonDecodedObject->error->message;
            if (!is_object($message))
            {
                return $message;
            }
            else
            {
                $messageArray = [];
                foreach ($message as $key => $value)
                {
                    if (is_array($value)) {
                        foreach ($value as $subValue) {
                            $messageArray[] = $subValue;
                        }
                    } else {
                        $messageArray[] = $value;
                    }
                }
                return implode(", ",$messageArray);
            }
        }
        return null;
    }
}
