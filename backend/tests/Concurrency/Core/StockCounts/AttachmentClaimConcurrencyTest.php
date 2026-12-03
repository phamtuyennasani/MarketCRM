<?php

namespace Tests\Concurrency\Core\StockCounts;

use App\Models\Attachment;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InventoryAttachments\ClaimHarness;
use Tests\Support\UsesGuardedDatabaseMigrations;

class AttachmentClaimConcurrencyTest extends TestCase
{
    use DatabaseMigrations, UsesGuardedDatabaseMigrations {
        UsesGuardedDatabaseMigrations::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_two_real_processes_cannot_bind_one_image_to_two_documents_and_losing_manifest_rolls_back(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->seed(PermissionSeeder::class);
        $site = Site::factory()->create();
        $shift = Shift::factory()->create(['site_id' => $site->id]);
        $actor = User::factory()->create();
        $actor->sites()->attach($site);
        $actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $first = WasteDocument::factory()->create(['shift_id' => $shift->id, 'created_by' => $actor->id]);
        $second = WasteDocument::factory()->create(['shift_id' => $shift->id, 'created_by' => $actor->id]);
        $image = Attachment::factory()->create(['owner_user_id' => $actor->id, 'site_id' => $site->id, 'purpose' => InventoryAttachments::WASTE_IMAGE]);
        $workers = (new ClaimHarness)->run('image_claim', (string) Str::uuid(), [
            'actor_id' => $actor->id, 'document_a' => $first->id, 'document_b' => $second->id, 'attachment_id' => $image->id,
        ]);
        $this->assertSame(['claimed' => true], $workers['a']['result']);
        $this->assertSame(['claimed' => false, 'errors' => ['attachment_ids.0']], $workers['b']['result']);
        $this->assertContains('database_contention_observed', array_column($workers['a']['events'], 'event'));
        foreach (['a', 'b'] as $role) {
            $this->assertContains('worker_booted', array_column($workers[$role]['events'], 'event'));
        }
        $this->assertNotSame($workers['a']['events'][0]['connection_id'], $workers['b']['events'][0]['connection_id']);
        $this->assertSame('WASTE_DOCUMENT', $image->fresh()->bound_source_type);
        $this->assertSame($first->id, $image->fresh()->bound_source_id);
        $this->assertSame([$image->id], $first->fresh()->attachment_ids);
        $this->assertSame([], $second->fresh()->attachment_ids);
        $this->assertSame(0, DB::table('stock_events')->count());
        $this->assertSame(0, DB::table('request_results')->count());
    }
}
