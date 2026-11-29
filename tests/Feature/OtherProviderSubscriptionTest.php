<?php

namespace Tests\Feature;

use Tests\Fixtures\Owner;
use Tests\TestCase;
use Whilesmart\Entitlements\Enums\SubscriptionStatus;
use Whilesmart\Entitlements\Models\Plan;
use Whilesmart\Entitlements\Models\Subscription;
use Whilesmart\EntitlementsCashier\Models\BillingProfile;

class OtherProviderSubscriptionTest extends TestCase
{
    public function test_a_stripe_cancellation_leaves_another_providers_subscription_alone(): void
    {
        $current = $this->stripeFixture('stripe-subscription-canceled');
        $other = $this->otherProviderSubscription($current['customer']);

        $this->deliver('stripe-subscription-deleted', $current);

        $this->assertSame(SubscriptionStatus::Active, $other->fresh()->status);
        $this->assertTrue($other->fresh()->isEntitling());
        $this->assertDatabaseCount('entitlement_subscriptions', 1);
    }

    public function test_a_stripe_purchase_gets_its_own_subscription_beside_another_providers(): void
    {
        $current = $this->stripeFixture('stripe-subscription');
        $other = $this->otherProviderSubscription($current['customer']);
        $plan = Plan::create(['key' => 'monthly', 'name' => 'Monthly', 'provider_price_id' => $current['items']['data'][0]['price']['id']]);

        $this->deliver('stripe-checkout-completed', $current);

        $this->assertSame($other->metadata, $other->fresh()->metadata);
        $stripe = Subscription::whereKeyNot($other->id)->firstOrFail();
        $this->assertSame($plan->id, $stripe->plan_id);
        $this->assertSame($current['id'], $stripe->metadata['stripe_subscription_id']);
    }

    private function otherProviderSubscription(string $customer): Subscription
    {
        $owner = Owner::create(['name' => 'Test Customer']);
        BillingProfile::forOwner($owner)->update(['stripe_id' => $customer]);
        $plan = Plan::create(['key' => 'store', 'name' => 'Store plan']);

        return Subscription::create([
            'owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->id, 'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active, 'current_period_end' => now()->addMonth(),
            'metadata' => ['provider' => 'app_store'],
        ]);
    }
}
