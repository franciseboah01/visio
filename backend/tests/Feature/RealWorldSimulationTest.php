<?php

namespace Tests\Feature;

use App\Enums\FilterRuleField;
use App\Enums\FilterRuleOperator;
use App\Enums\FilterRuleType;
use App\Enums\PlanCode;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\M3uSource;
use App\Models\Plan;
use App\Models\User;
use App\Services\M3u\M3uSyncService;
use App\Services\SubscriptionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class RealWorldSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_iptv_org_zip_import_and_full_user_journey(): void
    {
        $zipPath = dirname(base_path()).DIRECTORY_SEPARATOR.'iptv-master.zip';
        if (! is_file($zipPath) || ! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('Archive iptv-master.zip absente ou extension zip indisponible.');
        }

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);

        $ciM3u = (string) $zip->getFromName('iptv-master/streams/ci.m3u');
        $frM3u = (string) $zip->getFromName('iptv-master/streams/fr.m3u');
        $zip->close();

        $this->assertNotEmpty($ciM3u);
        $this->assertNotEmpty($frM3u);

        // Combiner les deux fichiers M3U réels (Côte d'Ivoire + France)
        $combinedM3u = $ciM3u."\n".$frM3u;

        $this->seed(DatabaseSeeder::class);
        $source = M3uSource::firstOrFail();

        // Filtre réaliste : garder uniquement les chaînes CI (Côte d'Ivoire)
        $source->filterRules()->create([
            'rule_type' => FilterRuleType::Include,
            'field' => FilterRuleField::Country,
            'operator' => FilterRuleOperator::Equals,
            'value' => 'CI',
            'is_active' => true,
        ]);

        $log = app(M3uSyncService::class)->sync($source, $combinedM3u);

        $this->assertSame(SyncStatus::Success, $log->status);
        $this->assertGreaterThan(100, $log->total_parsed);
        $this->assertGreaterThan(10, $log->total_created);
        // Aucune chaîne FR ne doit avoir été importée grâce à la règle Include Country=CI
        $this->assertSame(0, Channel::where('country', 'FR')->count());
        $this->assertGreaterThan(10, Channel::where('country', 'CI')->count());

        // Simulation parcours client réel sur 3 appareils (Mobile -> TV -> PC)
        $reg = $this->postJson('/api/v1/auth/register', [
            'name' => 'Awa Koné',
            'phone' => '+2250701020304',
            'password' => 'Visio2026!',
            'password_confirmation' => 'Visio2026!',
            'device_id' => 'real-android-01',
            'device_name' => 'Tecno Camon 30',
            'platform' => 'android_mobile',
        ])->assertCreated();

        $mobileToken = $reg->json('token');

        // Parcours des vraies chaînes CI importées
        $channelsRes = $this->withToken($mobileToken)
            ->withHeader('X-Device-Id', 'real-android-01')
            ->getJson('/api/v1/channels')
            ->assertOk();

        $firstChannelId = $channelsRes->json('channels.0.id');
        $this->assertNotNull($firstChannelId);

        // Résolution du flux réel + enregistrement dans l'historique
        $this->withToken($mobileToken)
            ->withHeader('X-Device-Id', 'real-android-01')
            ->getJson("/api/v1/channels/{$firstChannelId}/stream")
            ->assertOk()
            ->assertJsonStructure(['channel_id', 'display_name', 'stream_url', 'headers']);

        // Connexion sur 2e appareil (Android TV)
        $this->app['auth']->forgetGuards();
        $tvLogin = $this->postJson('/api/v1/auth/login', [
            'phone' => '+2250701020304',
            'password' => 'Visio2026!',
            'device_id' => 'real-tv-01',
            'device_name' => 'Xiaomi TV Stick 4K',
            'platform' => 'android_tv',
        ])->assertOk();

        // Activation abonnement Mensuel (2500 FCFA) par l'Admin
        $admin = User::where('role', UserRole::Admin)->firstOrFail();
        $client = User::where('phone', '+2250701020304')->firstOrFail();
        $monthly = Plan::where('code', PlanCode::Monthly->value)->firstOrFail();

        app(SubscriptionService::class)->activatePlan(
            user: $client,
            plan: $monthly,
            activatedBy: $admin,
            provider: 'manual',
            providerReference: 'MOMO-2026-001',
        );

        // Vérification côté client TV que l'abonnement est bien ACTIF
        $this->app['auth']->forgetGuards();
        $this->withToken($tvLogin->json('token'))
            ->withHeader('X-Device-Id', 'real-tv-01')
            ->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('subscription.status', 'active')
            ->assertJsonPath('subscription.plan_name', 'Mensuel')
            ->assertJsonPath('payments.0.amount_fcfa', 2500);
    }
}
