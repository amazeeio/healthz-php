<?php

namespace AmazeeIO\Health\Check;

use AmazeeIO\Health\EnvironmentCollection;
use Predis\Client;


class CheckRedis extends BooleanCheck
{

    protected $redisHost;

    protected $redisPort;

    protected $redisPassword;

    protected $redisScheme = 'tcp';

    protected $appliesInCurrentEnvironment = false;

    public function __construct(EnvironmentCollection $env)
    {
        // In general, the network service provided by the DBaaS/RaaS operators are used as a preference.
        // Hence the order we examine the env vars
        $this->redisHost = $env->get('REDIS_HOST',
            $env->get('REDIS_SERVICE_HOST'));
        // REDIS_PORT is only used if it is a valid TCP port, since Kubernetes may
        // inject a Docker-link style value for it (e.g. "tcp://10.0.0.1:6379").
        $this->redisPort = self::isValidPort($env->get('REDIS_PORT'))
            ? $env->get('REDIS_PORT')
            : $env->get('REDIS_SERVICE_PORT');
        $this->redisPassword = $env->get('REDIS_PASSWORD');
        // Use TLS when REDIS_SCHEME asks for it, otherwise plain TCP.
        if (in_array(strtolower((string) $env->get('REDIS_SCHEME')), ['tls', 'rediss'], true)) {
            $this->redisScheme = 'tls';
        }

        $this->appliesInCurrentEnvironment = !empty($this->redisHost) && !empty($this->redisPort);
    }

    protected static function isValidPort($port): bool
    {
        return filter_var($port, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
          ]) !== false;
    }

    public function appliesInCurrentEnvironment()
    {
        return $this->appliesInCurrentEnvironment;
    }

    public function result(): bool
    {
        try {
            $client = new Client($this->connectionParameters());

            $response = $client->executeRaw([
              'PING',
            ]);

            return $response == "PONG";
        } catch (\Exception $exception) {
            return false;
        }
    }


    protected function connectionParameters(): array
    {
        $parameters = [
          'scheme' => $this->redisScheme,
          'host' => $this->redisHost,
          'port' => $this->redisPort,
          'timeout' => '0.5',
        ];

        // Compare explicitly, since empty() would also drop a password of "0".
        if ($this->redisPassword !== null && $this->redisPassword !== '') {
            $parameters['password'] = $this->redisPassword;
        }

        return $parameters;
    }

    public function status()
    {
        if(!$this->result()) {
            return self::STATUS_FAIL;
        }

        return self::STATUS_PASS;
    }

    public function description()
    {
        return "This check tests to see if Redis is available";
    }

    public function shortName()
    {
        return "check_redis";
    }
}