<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('stripe_customer_id', 64)->nullable()->unique()->after('plan');
        });

        // One row per store subscription (Stripe now, Google Play later). users.plan is derived from these.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // stripe | google_play
            $table->string('provider_subscription_id', 191);
            $table->string('provider_customer_id', 191)->nullable();
            $table->string('plan_interval', 10)->nullable(); // month | year
            $table->string('status', 30);
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('ended_at')->nullable();
            $table->boolean('livemode')->default(false);
            $table->timestamps();

            $table->unique(['provider', 'provider_subscription_id']);
            $table->index(['user_id', 'status']);
        });

        // Webhook events already handled, so a retried delivery is not applied twice.
        Schema::create('billing_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id', 191);
            $table->string('type', 100);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_events');
        Schema::dropIfExists('subscriptions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['stripe_customer_id']);
            $table->dropColumn('stripe_customer_id');
        });
    }
};
