<?php

namespace Tests\Feature;

use App\Geo;
use App\Instance;
use App\Models\User;
use App\Operations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class GeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['instance.geo' => sys_get_temp_dir().'/geo-'.bin2hex(random_bytes(6))]);
        foreach (['asn', 'city'] as $name) {
            Geo::install(base_path("tests/Fixtures/geo/$name.mmdb"));
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(config('instance.geo'));
        parent::tearDown();
    }

    public function test_archive_import_rejects_truncation_and_preserves_last_good_database(): void
    {
        $folder = config('instance.geo');
        $db = Geo::path('City');
        $hash = hash_file('sha256', $db);
        $tar = new \PharData("$folder/db.tar");
        $tar->addFile($db, 'test/GeoLite2-City.mmdb');
        $archive = "$folder/download.gz";
        foreach ([false, true] as $partial) {
            $bytes = file_get_contents("$folder/db.tar");
            file_put_contents($archive, gzencode($partial ? substr($bytes, 0, 800) : $bytes));
            try {
                Geo::extract($archive, "$folder/extracted", 'GeoLite2-City');
                Geo::install("$folder/extracted", 'City');
                $this->assertFalse($partial);
            } catch (\RuntimeException) {
                $this->assertTrue($partial);
            }
            $this->assertSame($hash, hash_file('sha256', $db));
        }
    }

    public function test_web_status_checks_current_files_even_after_a_successful_download(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]));
        Instance::put('geo_City', ['status' => 'OK', 'time' => '2026-12-21', 'root' => '/scheduler/geo']);
        $this->assertSame('Ready', Geo::status('City')['state']);
        unlink(Geo::path('City'));
        $this->get('/admin/tools')->assertOk()->assertSee(__('File not found'))->assertSee('/scheduler/geo')->assertDontSee('OK 2026-12-21');
        copy(Geo::path('ASN'), Geo::path('City'));
        $this->assertSame('Invalid or unreadable database', Geo::status('City')['state']);
        Geo::install(base_path('tests/Fixtures/geo/city.mmdb'));
        $this->assertSame('Ready', Geo::status('City')['state']);
    }

    public function test_private_local_and_invalid_addresses(): void
    {
        $this->assertNull(Geo::open('context.ip'));
        Instance::put('geo', ['enabled' => true]);
        $this->assertNull(Geo::open(null));
        $geo = Geo::open('context.ip');
        foreach (['127.0.0.1', '10.1.1.1', '::1', 'fd00::1'] as $ip) {
            $this->assertSame(['private' => true], $geo->lookup($ip));
        }
        $this->assertSame([], $geo->lookup('not an ip'));
        $this->assertSame('GB', $geo->lookup('81.2.69.142')['country_code']);
        $this->assertSame('AS29518', $geo->lookup('89.160.20.128')['asn']);
    }

    public function test_enrichment_map_queries_and_country_alerts(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user)->post('/admin/tools', ['action' => 'geo', 'enabled' => 'on'])->assertForbidden();
        $admin = User::factory()->create(['admin' => true]);
        $this->actingAs($admin)->post('/admin/tools', ['action' => 'geo', 'enabled' => 'on', 'license' => 'testsecret'])->assertRedirect();
        $this->get('/admin/tools')->assertOk()->assertDontSee('testsecret');
        DB::table('projects')->insert(['id' => 1, 'name' => 'Test']);
        DB::table('streams')->insert(['id' => 1, 'project_id' => 1, 'name' => 'security', 'digest' => hash('sha256', 'token'), 'geo_path' => 'context.client.ip']);
        $send = fn ($ip) => $this->postJson('/api/v1/events', ['message' => 'Denied', 'level' => 'warning', 'context' => ['client' => ['ip' => $ip]]], ['Authorization' => 'Bearer token'])->assertCreated();
        $send('89.160.20.128');
        $send('81.2.69.142');
        $send('192.168.1.1');
        foreach (['geo.country_code:SE', 'geo.asn:AS29518', 'geo.private:true'] as $expr) {
            $this->assertSame(1, Operations::search(Operations::events(1), $expr)->count());
        }
        foreach (['countries', 'points', 'heat', 'security'] as $mode) {
            $this->assertCount(2, Geo::distribution(Operations::events(1), $mode));
        }
        DB::table('monitors')->insert(['name' => 'Repeated', 'kind' => 'count', 'stream_id' => 1, 'threshold' => 2, 'level' => 'warning', 'minutes' => 5, 'geo_group' => 'country', 'geo_query' => 'level:warning', 'created_at' => now()]);
        Operations::check();
        $this->assertFalse((bool) DB::table('monitors')->value('firing'));
        $send('89.160.20.128');
        Operations::check();
        $this->assertTrue((bool) DB::table('monitors')->value('firing'));
        $this->travel(6)->minutes();
        DB::table('monitors')->update(['geo_group' => 'new', 'threshold' => 1]);
        $send('89.160.20.128');
        Operations::check();
        $this->assertFalse((bool) DB::table('monitors')->value('firing'));
    }
}
