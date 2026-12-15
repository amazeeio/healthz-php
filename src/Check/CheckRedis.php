<?php

namespace AmazeeIO\Health\Check;

use AmazeeIO\Health\EnvironmentCollection;
use Predis\Client;


class CheckRedis extends BooleanCheck
{

    protected $redisHost;

    protected $redisPort;

    protected $redisPassword;

    /**
     * The connection scheme, or null if REDIS_SCHEME was not recognised.
     *
     * @var string|null
     */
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
        $this->redisPort = self::normalisePort($env->get('REDIS_PORT'))
            ?? $env->get('REDIS_SERVICE_PORT');
        $this->redisPassword = $env->get('REDIS_PASSWORD');
        $this->redisScheme = self::resolveScheme($env->get('REDIS_SCHEME'));

        $this->appliesInCurrentEnvironment = !empty($this->redisHost) && !empty($this->redisPort);
    }

    /**
     * Return the port as an integer if it is a valid TCP port, otherwise null.
     *
     * The integer is used rather than the original string, since validation
     * accepts surrounding whitespace (e.g. a trailing newline) that would
     * break the connection address.
     */
    protected static function normalisePort($port): ?int
    {
        $port = filter_var($port, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
          ]);

        return $port === false ? null : $port;
    }

    /**
     * Map REDIS_SCHEME to a Predis scheme, ignoring case and surrounding
     * whitespace: plain TCP when unset, blank, "tcp" or "redis"; TLS for "tls"
     * or "rediss". Returns null for any other value.
     */
    protected static function resolveScheme($scheme): ?string
    {
        $scheme = strtolower(trim((string) $scheme));

        if (in_array($scheme, ['', 'tcp', 'redis'], true)) {
            return 'tcp';
        }

        if (in_array($scheme, ['tls', 'rediss'], true)) {
            return 'tls';
        }

        return null;
    }

    protected function hasPassword(): bool
    {
        // Compare explicitly, since empty() would also drop a password of "0".
        return $this->redisPassword !== null && $this->redisPassword !== '';
    }

    public function appliesInCurrentEnvironment()
    {
        return $this->appliesInCurrentEnvironment;
    }

    public function result(): bool
    {
        // Predis sends AUTH as soon as it connects. If REDIS_SCHEME is not
        // recognised (e.g. a mistyped "tls"), don't risk sending the password
        // in plain text: fail without connecting.
        if ($this->redisScheme === null && $this->hasPassword()) {
            return false;
        }

        try {
            $client = new Client($this->connectionParameters());

            // Predis can raise PHP warnings before throwing, e.g. when a TLS
            // handshake fails or a TLS connection is reset. Silence warnings
            // while talking to Redis only, so they can't end up in the
            // response; the exception still fails the check.
            set_error_handler(function () {
                return true;
            }, E_WARNING);
            try {
                $response = $client->executeRaw([
                  'PING',
                ]);
            } finally {
                restore_error_handler();
            }

            return $response == "PONG";
        } catch (\Exception $exception) {
            return false;
        }
    }


    protected function connectionParameters(): array
    {
        $parameters = [
          'scheme' => $this->redisScheme ?? 'tcp',
          'host' => $this->redisHost,
          'port' => $this->redisPort,
          'timeout' => '0.5',
        ];

        if ($this->hasPassword()) {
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