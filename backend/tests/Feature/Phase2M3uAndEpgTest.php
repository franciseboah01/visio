<?php

namespace Tests\Feature;

use App\Enums\FilterRuleField;
use App\Enums\FilterRuleOperator;
use App\Enums\FilterRuleType;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Channel;
use App\Models\EpgProgram;
use App\Models\M3uSource;
use App\Models\User;
use App\Services\Epg\EpgSyncService;
use App\Services\M3u\M3uParserService;
use App\Services\M3u\M3uSyncService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2M3uAndEpgTest extends TestCase
{
    use RefreshDatabase;

    private function sampleIptvOrgM3u(): string
    {
        return <<<'M3U'
#EXTM3U
#EXTINF:-1 tvg-id="RTI1.ci@SD" tvg-logo="https://logo.example/rti1.png" group-title="General;News",RTI 1 (1080p)
#EXTVLCOPT:http-user-agent=VisioBot/1.0
#EXTVLCOPT:http-referrer=https://rti.ci/
https://video1.getstreamhosting.com:1936/8336/8336/playlist.m3u8
#EXTINF:-1 tvg-id="Africa24.fr@SD" tvg-logo="https://logo.example/a24.png" group-title="News",Africa 24 (720p) [Not 24/7]
https://africa24.vedge.infomaniak.com/livecast/ik:africa24/manifest.m3u8
#EXTINF:-1 tvg-id="TF1.fr@HD" group-title="General",TF1 (1080p) [Geo-blocked]
https://example.com/tf1/index.m3u8
#EXTINF:-1 tvg-id="ShopTV.us@SD" group-title="Shop",Shop TV (540p)
https://example.com/shop/index.m3u8
M3U;
    }

    public function test_parser_extracts_iptv_org_metadata_cleanly(): void
    {
        $parser = app(M3uParserService::class);
        $entries = iterator_to_array($parser->parseString($this->sampleIptvOrgM3u()));

        $this->assertCount(4, $entries);

        // RTI 1
        $rti = $entries[0];
        $this->assertSame('RTI 1', $rti->displayName);
        $this->assertSame('1080p', $rti->quality);
        $this->assertSame('CI', $rti->country);
        $this->assertSame(['General', 'News'], $rti->groups);
        $this->assertFalse($rti->isGeoBlocked);
        $this->assertFalse($rti->isNot247);
        $this->assertSame('VisioBot/1.0', $rti->httpUserAgent);
        $this->assertSame('https://rti.ci/', $rti->httpReferrer);

        // Africa 24
        $a24 = $entries[1];
        $this->assertSame('Africa 24', $a24->displayName);
        $this->assertSame('720p', $a24->quality);
        $this->assertSame('FR', $a24->country);
        $this->assertTrue($a24->isNot247);
        $this->assertFalse($a24->isGeoBlocked);

        // TF1 geo-blocked
        $this->assertTrue($entries[2]->isGeoBlocked);
        $this->assertSame('TF1', $entries[2]->displayName);
    }

    public function test_sync_applies_filters_and_respects_manual_override(): void
    {
        $this->seed(DatabaseSeeder::class);
        $source = M3uSource::firstOrFail();

        // Règles : Inclure CI et FR, mais exclure la catégorie Shop
        $source->filterRules()->create([
            'rule_type' => FilterRuleType::Include,
            'field' => FilterRuleField::Country,
            'operator' => FilterRuleOperator::Equals,
            'value' => 'CI',
            'is_active' => true,
        ]);
        $source->filterRules()->create([
            'rule_type' => FilterRuleType::Include,
            'field' => FilterRuleField::Country,
            'operator' => FilterRuleOperator::Equals,
            'value' => 'FR',
            'is_active' => true,
        ]);

        $syncService = app(M3uSyncService::class);
        $log = $syncService->sync($source, $this->sampleIptvOrgM3u());

        // 4 lues : TF1 exclue (exclude_geo_blocked=true), ShopTV exclue (country US), donc 2 retenues (RTI 1 + Africa 24)
        $this->assertSame(SyncStatus::Success, $log->status);
        $this->assertSame(4, $log->total_parsed);
        $this->assertSame(2, $log->total_matched);
        $this->assertSame(2, $log->total_created);
        $this->assertSame(2, Channel::count());

        // Modification manuelle par l'admin sur RTI 1
        $customCat = Category::create(['name' => 'Côte d\'Ivoire', 'slug' => 'cote-divoire', 'is_visible' => true]);
        $rti = Channel::where('tvg_id', 'RTI1.ci@SD')->firstOrFail();
        $rti->update([
            'display_name' => 'RTI 1 Officielle',
            'category_id' => $customCat->id,
            'is_active' => false,
            'manual_override' => true,
        ]);

        // Re-synchronisation : les personnalisations doivent être préservées
        $log2 = $syncService->sync($source, $this->sampleIptvOrgM3u());
        $this->assertSame(0, $log2->total_created);
        $this->assertSame(2, $log2->total_updated);

        $rti->refresh();
        $this->assertSame('RTI 1 Officielle', $rti->display_name);
        $this->assertSame($customCat->id, $rti->category_id);
        $this->assertFalse($rti->is_active);
    }

    public function test_epg_sync_imports_only_active_channels_within_window(): void
    {
        $this->seed(DatabaseSeeder::class);
        $source = M3uSource::firstOrFail();
        app(M3uSyncService::class)->sync($source, $this->sampleIptvOrgM3u());

        $start = now()->addMinutes(10)->utc()->format('YmdHis').' +0000';
        $stop = now()->addHours(1)->utc()->format('YmdHis').' +0000';

        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<tv>
    <programme start="{$start}" stop="{$stop}" channel="RTI1.ci@SD">
        <title lang="fr">Journal de 20h</title>
        <desc lang="fr">Édition principale</desc>
    </programme>
    <programme start="{$start}" stop="{$stop}" channel="UnknownChannel.xx@SD">
        <title>Ignored Show</title>
    </programme>
</tv>
XML;

        $result = app(EpgSyncService::class)->sync($source, $xml);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(1, EpgProgram::count());
        $this->assertDatabaseHas('epg_programs', [
            'tvg_id' => 'RTI1.ci@SD',
            'title' => 'Journal de 20h',
        ]);
    }

    public function test_filament_catalogue_tv_pages_are_accessible_to_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', UserRole::Admin)->firstOrFail();

        foreach (['/admin/m3u-sources', '/admin/m3u-filter-rules', '/admin/categories', '/admin/channels'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
