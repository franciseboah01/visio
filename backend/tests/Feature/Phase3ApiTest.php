<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Channel;
use App\Models\EpgProgram;
use App\Models\M3uSource;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\M3u\M3uSyncService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3ApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): Channel
    {
        $this->seed(DatabaseSeeder::class);
        $source = M3uSource::firstOrFail();

        $m3u = <<<'M3U'
#EXTM3U
#EXTINF:-1 tvg-id="RTI1.ci@SD" tvg-logo="https://logo.example/rti1.png" group-title="General",RTI 1 (1080p)
#EXTVLCOPT:http-user-agent=VisioPlayer/1.0
#EXTVLCOPT:http-referrer=https://rti.ci/
https://video1.getstreamhosting.com:1936/8336/8336/playlist.m3u8
#EXTINF:-1 tvg-id="Africa24.fr@SD" tvg-logo="https://logo.example/a24.png" group-title="News",Africa 24 (720p)
https://africa24.vedge.infomaniak.com/livecast/ik:africa24/manifest.m3u8
M3U;

        app(M3uSyncService::class)->sync($source, $m3u);

        return Channel::where('tvg_id', 'RTI1.ci@SD')->firstOrFail();
    }

    public function test_register_starts_trial_and_prevents_duplicate_phone(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Jean Kouassi',
            'phone' => '+225 07 00 00 00 01',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'dev-phone-1',
            'device_name' => 'Samsung S24',
            'platform' => 'android_mobile',
            'app_version' => '1.0.0',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.phone', '+2250700000001')
            ->assertJsonPath('subscription.status', 'trial')
            ->assertJsonPath('subscription.can_watch', true);

        // Doublon avec un autre formatage du même numéro -> rejeté (422)
        $this->postJson('/api/v1/auth/register', [
            'phone' => '+2250700000001',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'dev-phone-2',
            'device_name' => 'Autre Tel',
            'platform' => 'android_mobile',
        ])->assertUnprocessable();
    }

    public function test_two_device_limit_and_atomic_device_replacement(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Appareil 1 (inscription)
        $reg = $this->postJson('/api/v1/auth/register', [
            'phone' => '+2250700000002',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'dev-1',
            'device_name' => 'Android Mobile',
            'platform' => 'android_mobile',
        ])->assertCreated();

        $token1 = $reg->json('token');
        $device1Id = $reg->json('device.id');

        // Appareil 2 (login OK)
        $login2 = $this->postJson('/api/v1/auth/login', [
            'phone' => '+2250700000002',
            'password' => 'secret123',
            'device_id' => 'dev-2',
            'device_name' => 'Android TV Salon',
            'platform' => 'android_tv',
        ])->assertOk();

        $token2 = $login2->json('token');

        // Appareil 3 -> bloqué avec 409 DEVICE_LIMIT_REACHED + liste des 2 appareils
        $this->postJson('/api/v1/auth/login', [
            'phone' => '+2250700000002',
            'password' => 'secret123',
            'device_id' => 'dev-3',
            'device_name' => 'PC Windows',
            'platform' => 'windows',
        ])->assertConflict()
            ->assertJsonPath('code', 'DEVICE_LIMIT_REACHED')
            ->assertJsonCount(2, 'active_devices');

        // Appareil 3 avec replace_device_id = device1Id -> succès atomique
        $login3 = $this->postJson('/api/v1/auth/login', [
            'phone' => '+2250700000002',
            'password' => 'secret123',
            'device_id' => 'dev-3',
            'device_name' => 'PC Windows',
            'platform' => 'windows',
            'replace_device_id' => $device1Id,
        ])->assertOk();

        // Le token 1 est désormais révoqué (401)
        $this->app['auth']->forgetGuards();
        $this->withToken($token1)->withHeader('X-Device-Id', 'dev-1')
            ->getJson('/api/v1/me')
            ->assertUnauthorized();

        // Le token 2 et le token 3 fonctionnent
        $this->app['auth']->forgetGuards();
        $this->withToken($token2)->withHeader('X-Device-Id', 'dev-2')
            ->getJson('/api/v1/me')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($login3->json('token'))->withHeader('X-Device-Id', 'dev-3')
            ->getJson('/api/v1/devices')
            ->assertOk()
            ->assertJsonCount(2, 'devices');
    }

    public function test_catalog_stream_favorites_history_epg_and_subscription_guard(): void
    {
        $rti = $this->seedCatalog();

        EpgProgram::create([
            'tvg_id' => 'RTI1.ci@SD',
            'title' => 'Journal 20h',
            'description' => 'Actualités',
            'starts_at' => now()->subMinutes(15),
            'ends_at' => now()->addMinutes(45),
        ]);

        $reg = $this->postJson('/api/v1/auth/register', [
            'phone' => '+2250700000003',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'dev-tv-1',
            'device_name' => 'Xiaomi TV',
            'platform' => 'android_tv',
        ])->assertCreated();

        $token = $reg->json('token');
        $headers = ['X-Device-Id' => 'dev-tv-1'];

        // Plans publics
        $this->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonCount(4, 'plans')
            ->assertJsonPath('currency', 'XOF');

        // Catégories & Chaînes avec EPG en cours
        $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(2, 'categories');

        $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/channels?search=RTI')
            ->assertOk()
            ->assertJsonCount(1, 'channels')
            ->assertJsonPath('channels.0.current_program.title', 'Journal 20h');

        // Stream (retourne URL + headers #EXTVLCOPT et enregistre dans l'historique)
        $this->withToken($token)->withHeaders($headers)
            ->getJson("/api/v1/channels/{$rti->id}/stream")
            ->assertOk()
            ->assertJsonPath('stream_url', $rti->stream_url)
            ->assertJsonPath('headers.User-Agent', 'VisioPlayer/1.0')
            ->assertJsonPath('headers.Referer', 'https://rti.ci/');

        // Historique contient RTI 1
        $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/history')
            ->assertOk()
            ->assertJsonCount(1, 'history')
            ->assertJsonPath('history.0.id', $rti->id);

        // Favoris : ajout puis lecture puis retrait
        $this->withToken($token)->withHeaders($headers)
            ->postJson("/api/v1/favorites/{$rti->id}")
            ->assertCreated();

        $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/favorites')
            ->assertOk()
            ->assertJsonCount(1, 'favorites');

        $this->withToken($token)->withHeaders($headers)
            ->deleteJson("/api/v1/favorites/{$rti->id}")
            ->assertOk();

        // EPG 24h
        $this->withToken($token)->withHeaders($headers)
            ->getJson("/api/v1/channels/{$rti->id}/epg")
            ->assertOk()
            ->assertJsonCount(1, 'programs');

        // Passage de l'abonnement en EXPIRED -> accès chaînes bloqué (403 SUBSCRIPTION_REQUIRED)
        $user = User::where('phone', '+2250700000003')->firstOrFail();
        $user->latestSubscription->update([
            'status' => SubscriptionStatus::Expired,
            'ends_at' => now()->subDay(),
        ]);

        $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/channels')
            ->assertForbidden()
            ->assertJsonPath('code', 'SUBSCRIPTION_REQUIRED');

        $this->withToken($token)->withHeaders($headers)
            ->getJson("/api/v1/channels/{$rti->id}/stream")
            ->assertForbidden()
            ->assertJsonPath('code', 'SUBSCRIPTION_REQUIRED');

        // Passage en GRACE_PERIOD -> accès à nouveau autorisé
        $user->latestSubscription->update([
            'status' => SubscriptionStatus::GracePeriod,
            'grace_ends_at' => now()->addDay(),
        ]);

        $this->withToken($token)->withHeaders($headers)
            ->getJson('/api/v1/channels')
            ->assertOk();
    }

    public function test_parental_pin_and_security_isolation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $regA = $this->postJson('/api/v1/auth/register', [
            'phone' => '+2250700000010',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'dev-a',
            'device_name' => 'Phone A',
            'platform' => 'android_mobile',
        ])->assertCreated();

        $regB = $this->postJson('/api/v1/auth/register', [
            'phone' => '+2250700000011',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'dev-b',
            'device_name' => 'Phone B',
            'platform' => 'android_mobile',
        ])->assertCreated();

        $tokenA = $regA->json('token');
        $deviceBId = $regB->json('device.id');

        // User A ne peut PAS révoquer l'appareil de User B (404)
        $this->withToken($tokenA)->withHeader('X-Device-Id', 'dev-a')
            ->deleteJson("/api/v1/devices/{$deviceBId}")
            ->assertNotFound();

        $this->assertTrue(UserDevice::findOrFail($deviceBId)->isActive());

        // Contrôle parental : définition PIN, vérification OK et mauvais PIN
        $this->withToken($tokenA)->withHeader('X-Device-Id', 'dev-a')
            ->postJson('/api/v1/parental/pin', ['pin' => '1234', 'enabled' => true])
            ->assertOk()
            ->assertJsonPath('has_pin', true);

        $this->withToken($tokenA)->withHeader('X-Device-Id', 'dev-a')
            ->postJson('/api/v1/parental/verify', ['pin' => '1234'])
            ->assertOk()
            ->assertJsonPath('verified', true);

        $this->withToken($tokenA)->withHeader('X-Device-Id', 'dev-a')
            ->postJson('/api/v1/parental/verify', ['pin' => '9999'])
            ->assertUnprocessable()
            ->assertJsonPath('verified', false);

        // X-Device-Id falsifié -> 401 DEVICE_MISMATCH
        $this->withToken($tokenA)->withHeader('X-Device-Id', 'wrong-device-id')
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'DEVICE_MISMATCH');
    }
}
