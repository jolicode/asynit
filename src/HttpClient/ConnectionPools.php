<?php

namespace Asynit\HttpClient;

use Amp\Http\Client\Connection\ConnectionPool;
use Amp\Http\Client\Connection\DefaultConnectionFactory;
use Amp\Http\Client\Connection\UnlimitedConnectionPool;
use Amp\Socket\ClientTlsContext;
use Amp\Socket\ConnectContext;
use Asynit\Attribute\HttpClientConfiguration;

/**
 * Connection pools shared by every HTTP client of a run.
 *
 * Each test builds its own client, and PHPUnit keeps every test alive until the end of the run: with a pool per
 * client, each test would keep its connections open, until the run outgrows the 1024 descriptors stream_select()
 * can watch. Sharing the pool keeps the number of connections bound to the number of concurrent requests. A pool
 * already opens as many connections as there are concurrent requests, so sharing it never makes a test wait.
 *
 * The pool reuses a connection for any request to the same authority, whatever TLS settings opened it, so clients
 * with different TLS settings must not share a pool: a test verifying certificates would otherwise reuse a
 * connection opened without verification.
 *
 * @internal
 */
final class ConnectionPools
{
    /** @var array<string, ConnectionPool> */
    private static array $pools = [];

    public static function get(HttpClientConfiguration $configuration): ConnectionPool
    {
        $key = $configuration->allowSelfSignedCertificate ? 'without-peer-verification' : 'with-peer-verification';

        return self::$pools[$key] ??= self::create($configuration);
    }

    private static function create(HttpClientConfiguration $configuration): ConnectionPool
    {
        $tlsContext = new ClientTlsContext('');

        if ($configuration->allowSelfSignedCertificate) {
            $tlsContext = $tlsContext->withoutPeerVerification();
        }

        $connectContext = (new ConnectContext())->withTlsContext($tlsContext);

        return new UnlimitedConnectionPool(new DefaultConnectionFactory(null, $connectContext));
    }
}
