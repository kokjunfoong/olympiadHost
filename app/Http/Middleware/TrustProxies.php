<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * From TRUSTED_PROXIES (config app.trusted_proxies): `*`, or a comma list of IPs/CIDRs such as the
     * docker network the reverse proxy forwards from. Empty: no proxy is trusted and X-Forwarded-* is ignored.
     *
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $value = trim((string) config('app.trusted_proxies', ''));
        if ($value === '') {
            return null;
        }
        if ($value === '*') {
            return '*';
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;
}
