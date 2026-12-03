<?php

namespace App\Ai;

use Illuminate\Http\Client\RequestException;
use Throwable;

/** A short, key-free description of a failed call for the usage log; the provider's own message is never stored. */
final class ErrorSummary
{
    public static function of(Throwable $e): string
    {
        $status = self::status($e);

        return self::category($e).($status !== null ? " (HTTP $status)" : '').' - '.class_basename($e);
    }

    public static function category(Throwable $e): string
    {
        $status = self::status($e);

        return match (true) {
            $status === 401 || $status === 403 => 'auth',
            $status === 429 => 'rate_limited',
            $status === 408 || $status === 504 || self::mentions($e, ['timed out', 'timeout']) => 'timeout',
            $status !== null && $status >= 500 => 'provider_error',
            $status !== null && $status >= 400 => 'bad_request',
            self::mentions($e, ['could not resolve', 'connection']) => 'network',
            default => 'error',
        };
    }

    private static function status(Throwable $e): ?int
    {
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            if ($x instanceof RequestException) {
                return $x->response->status();
            }
            if (method_exists($x, 'getStatusCode') && is_int($x->getStatusCode())) {
                return $x->getStatusCode();
            }
            if (property_exists($x, 'statusCode') && is_int($x->statusCode ?? null)) {
                return $x->statusCode;
            }
            if ($x->getCode() >= 400 && $x->getCode() < 600) {
                return (int) $x->getCode();
            }
            if (preg_match('/\[([45]\d\d)\]/', $x->getMessage(), $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }

    private static function mentions(Throwable $e, array $needles): bool
    {
        $text = strtolower($e->getMessage());
        foreach ($needles as $n) {
            if (str_contains($text, $n)) {
                return true;
            }
        }

        return false;
    }
}
