<?php

namespace AmazeeIO\Health;


use Illuminate\Support\Collection;

class EnvironmentCollection extends Collection
{

    /**
     * Build the environment from $_SERVER, excluding request headers.
     *
     * PHP exposes request headers in $_SERVER as HTTP_* entries. These are
     * client controlled, so they are dropped to ensure that configuration can
     * only come from the server environment and FastCGI parameters.
     *
     * @param array $server
     *
     * @return static
     */
    public static function fromServer(array $server)
    {
        return new static(array_filter($server, function ($key) {
            return strpos((string) $key, 'HTTP_') !== 0;
        }, ARRAY_FILTER_USE_KEY));
    }
}