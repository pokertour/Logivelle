<?php

namespace Tests\Feature;

use App\Archive;
use App\Snapshot;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SnapshotTest extends TestCase
{
    use DatabaseMigrations;

    public function test_external_objects_are_embedded_and_restored_without_source(): void
    {
        $dir = sys_get_temp_dir().'/snapshot-'.bin2hex(random_bytes(6));
        mkdir($dir.'/mount', 0700, true);
        config(['archives.root' => $dir]);
        DB::table('projects')->insert(['id' => 1, 'name' => 'Example']);
        DB::table('destinations')->insert(['id' => 1, 'project_id' => 1, 'name' => 'Local', 'driver' => 'path', 'settings' => encrypt(['folder' => 'mount'])]);
        DB::table('projects')->update(['destination_id' => 1]);
        DB::table('streams')->insert(['project_id' => 1, 'name' => 'web', 'digest' => hash('sha256', 'sample')]);
        $this->withToken('sample')->postJson('/api/v1/events', ['message' => 'sample data', 'level' => 'info'])->assertCreated();
        $this->assertSame(0, Archive::compact());
        $this->assertDatabaseHas('log_blocks', ['destination_id' => 1]);
        Snapshot::create($dir.'/backup');
        rename($dir.'/mount', $dir.'/offline');
        Snapshot::create($dir.'/copy', $dir.'/backup');
        $copy = new \PDO('sqlite:'.$dir.'/copy');
        $block = $copy->query('SELECT * FROM log_blocks')->fetchObject();
        $this->assertNull($block->destination_id);
        $this->assertStringContainsString('sample data', \App\Archive::decoded($block));
        $backup = new \PDO('sqlite:'.$dir.'/backup');
        $backup->exec("UPDATE log_blocks SET body = 'damaged'");
        try {
            Snapshot::create($dir.'/invalid', $dir.'/backup');
            $this->fail('Corrupted backup restored');
        } catch (\RuntimeException $error) {
            $this->assertSame('Invalid block.', $error->getMessage());
            $this->assertFileDoesNotExist($dir.'/invalid');
        }
        DB::table('events')->delete();
        DB::table('log_blocks')->delete();
        $this->expectException(\RuntimeException::class);
        Snapshot::create($dir.'/copy', $dir.'/backup');
    }
}
