<?php

include_once(__DIR__ . "/vendor/autoload.php");

use AmazeeIO\Health\CheckDriver;

// Note, we don't use 500s because of potential negative caching
// for example, Akamai
const DEFAULT_FAIL_HTTP_RESPONSE = 500;

$psr17Factory = new \Nyholm\Psr7\Factory\Psr17Factory();

try {
    //Wrap any environment vars we want to pass to our checks
    $environment = \AmazeeIO\Health\EnvironmentCollection::fromServer($_SERVER);

    $creator = new \Nyholm\Psr7Server\ServerRequestCreator(
      $psr17Factory, // ServerRequestFactory
      $psr17Factory, // UriFactory
      $psr17Factory, // UploadedFileFactory
      $psr17Factory  // StreamFactory
    );

    $serverRequest = $creator->fromGlobals();

    $driver = new CheckDriver();
    foreach (include(__DIR__ . '/checks.conf.php') as $check) {
        $driver->registerCheck(new $check($environment));
    }
    $queryParams = $serverRequest->getQueryParams();

    if(key_exists("format", $queryParams) && $queryParams["format"] == "prometheus") {
        $formatter = new \AmazeeIO\Health\Format\PrometheusFormat($driver);
    } else {
        $formatter = new \AmazeeIO\Health\Format\JsonFormat($driver);
    }

    // Fall back to the default if the configured failure code is not a valid
    // HTTP status code, rather than erroring.
    $failCode = filter_var(
      $environment->get('HEALTHZ_PHP_HTTP_FAIL_CODE', DEFAULT_FAIL_HTTP_RESPONSE),
      FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 100, 'max_range' => 599]]
    );
    if ($failCode === false) {
        $failCode = DEFAULT_FAIL_HTTP_RESPONSE;
    }

    $responseBody = $psr17Factory->createStream($formatter->formattedResults());
    $response = $psr17Factory->createResponse($driver->pass() ? 200 : $failCode)->withBody($responseBody)
      ->withHeader('Content-Type', $formatter->httpHeaderContentType());
} catch (\Throwable $exception) {
    // Never expose error details from this public endpoint.
    $response = $psr17Factory->createResponse(DEFAULT_FAIL_HTTP_RESPONSE)
      ->withBody($psr17Factory->createStream('{"error":"health check failed"}'))
      ->withHeader('Content-Type', 'application/json');
}

$response = $response
  ->withHeader('Cache-Control','must-revalidate, no-cache, private')
  ->withHeader('Vary','User-Agent');

(new \Laminas\HttpHandlerRunner\Emitter\SapiEmitter())->emit($response);
