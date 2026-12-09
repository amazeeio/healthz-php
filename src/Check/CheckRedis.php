<?php

namespace AmazeeIO\Health\Check;

use AmazeeIO\Health\EnvironmentCollection;
use Predis\Client;


class CheckRedis extends BooleanCheck
{

    protected $redisHost;

    protected $redisPort;

    protected $redisPassword;

    protected $appliesInCurrentEnvironment = false;

    public function __construct(EnvironmentCollection $env)
    {
        // In general, the network service provided by the DBaaS/RaaS operators are used as a preference.
        // Hence the order we examine the env vars
        $this->redisHost = $env->get('REDIS_HOST',
            $env->get('REDIS_SERVICE_HOST'));
        // REDIS_PORT is only used if it is numeric, since Kubernetes may inject a
        // Docker-link style value for it (e.g. "tcp://10.0.0.1:6379").
        $this->redisPort = is_numeric($env->get('REDIS_PORT'))
            ? $env->get('REDIS_PORT')
            : $env->get('REDIS_SERVICE_PORT');
        $this->redisPassword = $env->get('REDIS_PASSWORD');

        $this->appliesInCurrentEnvironment = !empty($this->redisHost) && !empty($this->redisPort);
    }

    public function appliesInCurrentEnvironment()
    {
        return $this->appliesInCurrentEnvironment;
    }

    public function result(): bool
    {
        try {
            $parameters = [
              'scheme' => 'tcp',
              'host' => $this->redisHost,
              'port' => $this->redisPort,
              'timeout' => '0.5',
            ];

            if (!empty($this->redisPassword)) {
                $parameters['password'] = $this->redisPassword;
            }

            $client = new Client($parameters);

            $response = $client->executeRaw([
              'PING',
            ]);

            return $response == "PONG";
        } catch (\Exception $exception) {
            return false;
        }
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