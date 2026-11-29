<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Cashier\CashierServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Whilesmart\Entitlements\EntitlementsServiceProvider;
use Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider;
use Whilesmart\OwnerAccess\OwnerAccessServiceProvider;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function stripeSignature(string $payload, string $secret): string
    {
        $timestamp = time();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }

    protected function stripeFixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__.'/Fixtures/'.$name.'.json'), true);
    }

    /**
     * Posts a signed Stripe webhook while Stripe answers every subscription
     * lookup with $current.
     */
    protected function deliver(string $fixture, array $current, int $requests = 2): void
    {
        config(['cashier.secret' => 'your-api-key-here', 'cashier.webhook.secret' => 'your-webhook-secret-here']);
        $client = \Mockery::mock(ClientInterface::class);
        $client->shouldReceive('request')->times($requests)
            ->withArgs(fn ($method, $url) => $method === 'get' && str_ends_with($url, '/subscriptions/'.$current['id']))
            ->andReturn([json_encode($current), 200, []]);
        ApiRequestor::setHttpClient($client);
        $payload = file_get_contents(__DIR__.'/Fixtures/'.$fixture.'.json');

        try {
            $this->call('POST', '/stripe/webhook', server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => $this->stripeSignature($payload, 'your-webhook-secret-here'),
            ], content: $payload)->assertOk();
        } finally {
            ApiRequestor::setHttpClient(CurlClient::instance());
        }
    }

    protected function defineDatabaseMigrations(): void
    {
        // The entitlements and this package's migrations load through their
        // providers; add a table for the test owner.
        Schema::create('owners', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
    }

    protected function getPackageProviders($app): array
    {
        return [
            OwnerAccessServiceProvider::class,
            CashierServiceProvider::class,
            EntitlementsServiceProvider::class,
            EntitlementsCashierServiceProvider::class,
        ];
    }
}
