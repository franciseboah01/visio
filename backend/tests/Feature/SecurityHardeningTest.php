<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Channel;
use App\Models\M3uSource;
use App\Models\User;
use App\Services\M3u\ChannelHealthService;
use App\Services\M3u\M3uParserService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_hidden_category_channel_cannot_be_streamed_or_queried_via_epg(): void
    {
        $this->seed(DatabaseSeeder::class);
        $source = M3uSource::firstOrFail();

        $hiddenCategory = Category::create([
            'name' => 'Privée',
            'slug' => 'privee',
            'is_visible' => false,
        ]);

        $channel = Channel::create([
            'm3u_source_id' => $source->id,
            'category_id' => $hiddenCategory->id,
            'external_hash' => hash('sha256', 'https://example.com/hidden.m3u8'),
            'source_name' => 'Hidden TV',
            'display_name' => 'Hidden TV',
            'stream_url' => 'https://example.com/hidden.m3u8',
            'is_active' => true,
        ]);

        $reg = $this->postJson('/api/v1/auth/register', [
            'phone' => '+2250799999901',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'sec-dev-1',
            'device_name' => 'Test Phone',
            'platform' => 'android_mobile',
        ])->assertCreated();

        $token = $reg->json('token');

        $this->withToken($token)->withHeader('X-Device-Id', 'sec-dev-1')
            ->getJson("/api/v1/channels/{$channel->id}/stream")
            ->assertNotFound();

        $this->withToken($token)->withHeader('X-Device-Id', 'sec-dev-1')
            ->getJson("/api/v1/channels/{$channel->id}/epg")
            ->assertNotFound();
    }

    public function test_m3u_parser_rejects_non_http_schemes_and_healthcheck_blocks_ssrf(): void
    {
        $parser = app(M3uParserService::class);
        $maliciousM3u = <<<'M3U'
#EXTM3U
#EXTINF:-1,Local File
file:///etc/passwd
#EXTINF:-1,Gopher
gopher://127.0.0.1:6379/_INFO
#EXTINF:-1,Valid HTTP
https://example.com/live/stream.m3u8
M3U;

        $entries = iterator_to_array($parser->parseString($maliciousM3u));
        $this->assertCount(1, $entries);
        $this->assertSame('https://example.com/live/stream.m3u8', $entries[0]->streamUrl);

        $health = app(ChannelHealthService::class);
        $this->assertFalse($health->isSafePublicHttpUrl('http://127.0.0.1:8000/admin'));
        $this->assertFalse($health->isSafePublicHttpUrl('http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse($health->isSafePublicHttpUrl('http://192.168.1.1/stream.m3u8'));
        $this->assertFalse($health->isSafePublicHttpUrl('http://10.0.0.5/stream.m3u8'));
        $this->assertFalse($health->isSafePublicHttpUrl('http://localhost/test'));
        $this->assertFalse($health->isSafePublicHttpUrl('file:///etc/passwd'));
    }

    public function test_register_cannot_escalate_role_and_security_headers_are_present(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->postJson('/api/v1/auth/register', [
            'phone' => '+2250799999902',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'admin',
            'is_active' => true,
            'device_id' => 'sec-dev-2',
            'device_name' => 'Attacker',
            'platform' => 'android_mobile',
        ])->assertCreated();

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $user = User::where('phone', '+2250799999902')->firstOrFail();
        $this->assertSame(UserRole::Client, $user->role);
    }
}
