<?php

namespace SonarSoftware\CustomerPortalFramework\Helpers;

use Dotenv\Dotenv;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;

class HttpHelper
{
    private $guzzle;

    /**
     * HttpHelper constructor.
     */
    public function __construct()
    {
        $this->guzzle = new Client();
        //This is to maintain backwards compatibility with the old file location.
        if (file_exists(__DIR__ . '/../../../../../.env')) {
            $dotenv = Dotenv::createImmutable(__DIR__ . '/../../../../../');
        } else if (file_exists(__DIR__ . '/../.env')) {
            $dotenv = Dotenv::createImmutable(__DIR__ . '/../');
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
     * @return mixed
     * @throws ApiException
     */
    public function post($endpoint, $array)
    {
        try {
            $response = $this->guzzle->post($this->cleanEndpoint($endpoint), [
                'headers' => [
                    'Content-Type' => 'application/json; charset=utf-8',
                    'timeout' => 20,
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

        $body = json_decode($response->getBody());

        return $body->data;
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
                'headers' => [
                    'timeout' => 20,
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

        $body = json_decode($response->getBody());

        return $body->data;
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
                    'timeout' => 20,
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

        $body = json_decode($response->getBody());

        return $body->data;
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
                    'timeout' => 20,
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

        $body = json_decode($response->getBody());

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
     * @param TransferException $e
     * @return ApiException
     */
    private function toApiException(TransferException $e)
    {
        $response = $e instanceof RequestException ? $e->getResponse() : null;
        if ($response === null)
        {
            return new ApiException("The Sonar API could not be reached.");
        }

        $decoded = json_decode((string)$response->getBody());
        if (!is_object($decoded) || !property_exists($decoded, "error") || !is_object($decoded->error) || !property_exists($decoded->error, "message"))
        {
            return new ApiException("The Sonar API returned an unexpected response (HTTP " . $response->getStatusCode() . ").");
        }

        return new ApiException((string)$this->transformErrorToMessage($decoded));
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
