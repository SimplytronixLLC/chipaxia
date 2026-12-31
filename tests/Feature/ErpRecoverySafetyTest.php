<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ErpController;
use App\Models\SourcingRequest;
use App\Services\Erp\CustomerMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ErpRecoverySafetyTest extends TestCase
{
    use RefreshDatabase;

    public static function blockedCases(): array
    {
        return [['company'], ['contact'], ['country'], ['incomplete'], ['active'], ['synced'], ['writes']];
    }

    #[DataProvider('blockedCases')]
    public function test_recovery_refuses_unsafe_state(string $case): void
    {
        config(['erp.enabled' => true, 'erp.writes_enabled' => $case === 'writes', 'cache.default' => 'array']);
        $rfq = SourcingRequest::create(['reference' => 'RECOVERY-TEST', 'company' => 'Example LLC', 'contact_name' => 'Test Buyer', 'contact_email' => 'buyer@example.com', 'country_code' => 'US', 'part_number' => 'TEST', 'quantity' => 1, 'status' => 'open', 'urgency' => 'standard', 'lifecycle_need' => 'cost_reduction']);
        $id = DB::table('erp_rfq_links')->insertGetId(['sourcing_request_id' => $rfq->id, 'erp_thirdparty_id' => 2, 'status' => $case === 'synced' ? 'synced' : 'write_uncertain', 'attempts' => 1, 'created_at' => now(), 'updated_at' => now()]);
        if ($case === 'active') {
            DB::table('erp_rfq_sync_runs')->insert(['sourcing_request_id' => $rfq->id, 'status' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
        }
        $match = $this->mock(CustomerMatch::class);
        if (in_array($case, ['active', 'synced', 'writes', 'company'], true)) {
            $match->shouldNotReceive('preflight');
        } else {
            $match->shouldReceive('preflight')->once()->andReturn([
                'company' => ['reason' => 'Verify company identity before linking', 'candidates' => [['erp_id' => 2, 'name_match' => true, 'country_match' => $case !== 'country']]],
                'contact_candidates' => [['erp_contact_id' => 1, 'erp_thirdparty_id' => 2]],
                'contact_scan_complete' => $case !== 'incomplete', 'local_links' => [],
            ]);
        }
        $request = Request::create('/', 'POST', ['confirmed' => true, 'company_id' => $case === 'company' ? 3 : 2, 'contact_id' => $case === 'contact' ? 3 : 1, 'reason' => 'Negative recovery test']);
        $before = DB::table('erp_rfq_links')->where('id', $id)->first();
        app(ErpController::class)->recoverMapping($request, $id, $match);
        $this->assertEquals($before, DB::table('erp_rfq_links')->where('id', $id)->first());
        $this->assertDatabaseCount('erp_mapping_recoveries', 0);
    }
}
