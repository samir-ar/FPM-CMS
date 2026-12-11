<?php

namespace Tests\Feature;

use App\Support\FpmConnectGateway;
use Tests\TestCase;

/** The gateway must be built with an HTTP client that does NOT throw on 401/403 (2026-12-11). */
class ConnectGatewayBindingTest extends TestCase
{
    public function test_container_builds_the_gateway_with_a_client_that_returns_4xx_instead_of_throwing()
    {
        $gateway = app(FpmConnectGateway::class);
        $prop = new \ReflectionProperty($gateway, 'http');
        $prop->setAccessible(true);

        $this->assertFalse($prop->getValue($gateway)->getConfig('http_errors'));
    }
}
