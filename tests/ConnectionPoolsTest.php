<?php

namespace Asynit\Tests;

use Asynit\Attribute\HttpClientConfiguration;
use Asynit\HttpClient\ConnectionPools;

/**
 * Every test builds its own client: they must share their connections, so a run does not keep one per test open.
 */
class ConnectionPoolsTest extends \PHPUnit\Framework\TestCase
{
    public function test_clients_share_a_pool_whatever_their_client_settings()
    {
        $this->assertSame(
            ConnectionPools::get(new HttpClientConfiguration()),
            ConnectionPools::get(new HttpClientConfiguration(timeout: 1, retry: 3, baseUri: 'http://127.0.0.1:8081')),
        );
    }

    public function test_clients_with_different_tls_settings_do_not_share_a_pool()
    {
        $this->assertNotSame(
            ConnectionPools::get(new HttpClientConfiguration()),
            ConnectionPools::get(new HttpClientConfiguration(allowSelfSignedCertificate: true)),
        );
    }
}
