<?php

namespace Tests\Feature;

use App\Enums\PlanCode;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_admin_plans_and_default_settings(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@visio.local',
            'role' => UserRole::Admin->value,
        ]);

        $this->assertSame(4, Plan::count());
        $this->assertDatabaseHas('plans', ['code' => PlanCode::Monthly->value]);
        $this->assertDatabaseHas('plans', ['code' => PlanCode::Quarterly->value]);
        $this->assertDatabaseHas('plans', ['code' => PlanCode::Semiannual->value]);
        $this->assertDatabaseHas('plans', ['code' => PlanCode::Annual->value]);

        $this->assertSame(3, AppSetting::trialDays());
        $this->assertSame(2, AppSetting::graceDays());
        $this->assertSame(2, AppSetting::maxDevicesPerUser());
    }

    public function test_trial_can_only_be_started_once_and_allows_watching(): void
    {
        $this->seed(DatabaseSeeder::class);
        $service = app(SubscriptionService::class);
        $user = User::factory()->create();

        $trial = $service->startTrialIfEligible($user);

        $this->assertNotNull($trial);
        $this->assertSame(SubscriptionStatus::Trial, $trial->status);
        $this->assertTrue($user->fresh()->canWatch());

        // Second call must not create another trial
        $this->assertNull($service->startTrialIfEligible($user->fresh()));
        $this->assertSame(1, $user->subscriptions()->count());
    }

    public function test_activate_plan_and_sync_lifecycle_transitions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $service = app(SubscriptionService::class);
        $admin = User::where('role', UserRole::Admin)->firstOrFail();
        $client = User::factory()->create();
        $monthly = Plan::where('code', PlanCode::Monthly->value)->firstOrFail();

        $subscription = $service->activatePlan(
            user: $client,
            plan: $monthly,
            activatedBy: $admin,
            provider: 'manual',
            providerReference: 'REF-001',
        );

        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNotNull($subscription->grace_ends_at);
        $this->assertTrue($client->fresh()->canWatch());
        $this->assertDatabaseHas('payments', [
            'user_id' => $client->id,
            'plan_id' => $monthly->id,
            'amount_fcfa' => $monthly->price_fcfa,
            'provider_reference' => 'REF-001',
        ]);

        // Simuler dépassement de ends_at mais toujours dans grace_ends_at
        $subscription->update([
            'ends_at' => now()->subHour(),
            'grace_ends_at' => now()->addDay(),
        ]);

        $stats = $service->syncStatuses();
        $this->assertSame(1, $stats['moved_to_grace']);
        $this->assertSame(SubscriptionStatus::GracePeriod, $subscription->fresh()->status);
        $this->assertTrue($client->fresh()->canWatch());

        // Simuler dépassement de grace_ends_at
        $subscription->update(['grace_ends_at' => now()->subMinute()]);

        $this->artisan('visio:sync-subscriptions')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);
        $this->assertFalse($client->fresh()->canWatch());
    }

    public function test_filament_admin_pages_are_accessible_only_to_admins(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', UserRole::Admin)->firstOrFail();
        $client = User::factory()->create();

        // Client cannot access /admin
        $this->actingAs($client)->get('/admin')->assertForbidden();

        // Admin can access dashboard and all Phase 1 resources & settings
        $urls = [
            '/admin',
            '/admin/plans',
            '/admin/users',
            '/admin/subscriptions',
            '/admin/user-devices',
            '/admin/payments',
            '/admin/manage-settings',
        ];

        foreach ($urls as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
