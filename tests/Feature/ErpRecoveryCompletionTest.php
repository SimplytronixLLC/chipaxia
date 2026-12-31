<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ErpController;
use App\Models\SourcingRequest;
use App\Models\User;
use App\Services\Erp\CustomerMatch;
use App\Services\Erp\DolibarrClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ErpRecoveryCompletionTest extends TestCase
{
    use RefreshDatabase;

    private function rfq(): SourcingRequest
    {
        config(['erp.enabled' => true, 'erp.writes_enabled' => false, 'cache.default' => 'array']);

        return SourcingRequest::create(['reference' => 'COMPLETION-TEST', 'company' => 'Example LLC', 'contact_name' => 'Test Buyer', 'contact_email' => 'buyer@example.com', 'country_code' => 'US', 'part_number' => 'TEST', 'quantity' => 1, 'status' => 'open', 'urgency' => 'standard', 'lifecycle_need' => 'cost_reduction']);
    }

    private function requestFor(array $data): Request
    {
        $actor = User::factory()->create();
        $request = Request::create('/', 'POST', $data + ['confirmed' => true, 'reason' => 'Controlled recovery test']);
        $request->setUserResolver(fn () => $actor);

        return $request;
    }

    public static function contactCases(): array
    {
        return [['success'], ['duplicate'], ['timeout'], ['disabled']];
    }

    #[DataProvider('contactCases')]
    public function test_missing_contact_recovery(string $case): void
    {
        $rfq = $this->rfq();
        config(['erp.writes_enabled' => $case !== 'disabled']);
        $id = DB::table('erp_rfq_links')->insertGetId(['sourcing_request_id' => $rfq->id, 'erp_thirdparty_id' => 2, 'status' => 'write_uncertain', 'attempts' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $match = $this->mock(CustomerMatch::class);
        $client = $this->mock(DolibarrClient::class);
        if ($case === 'disabled') {
            $match->shouldNotReceive('preflight');
        } else {
            $match->shouldReceive('preflight')->once()->andReturn([
                'company' => ['reason' => 'Verify company identity before linking', 'candidates' => [['erp_id' => 2, 'name_match' => true, 'country_match' => true]]],
                'contact_candidates' => $case === 'duplicate' ? [['erp_contact_id' => 1, 'erp_thirdparty_id' => 2]] : [],
                'contact_scan_complete' => true, 'local_links' => [],
            ]);
        }
        if ($case === 'success') {
            $client->shouldReceive('createContact')->once()->with(2, 'Test Buyer', 'buyer@example.com', null)->andReturn(77);
        } elseif ($case === 'timeout') {
            $client->shouldReceive('createContact')->once()->andThrow(new \RuntimeException('Simulated timeout'));
        } else {
            $client->shouldNotReceive('createContact');
        }
        app(ErpController::class)->recoverMissingContact($this->requestFor(['company_id' => 2]), $id, $match, $client);
        $this->assertDatabaseHas('erp_rfq_links', ['id' => $id, 'status' => $case === 'success' ? 'synced' : 'write_uncertain', 'erp_contact_id' => $case === 'success' ? 77 : null]);
        $this->assertDatabaseCount('erp_mapping_recoveries', match ($case) {
            'success' => 2,'timeout' => 1,default => 0
        });
        if (in_array($case, ['success', 'timeout'], true)) {
            $this->assertDatabaseHas('erp_rfq_sync_runs', ['sourcing_request_id' => $rfq->id, 'status' => $case === 'success' ? 'synced' : 'failed']);
        } else {
            $this->assertDatabaseCount('erp_rfq_sync_runs', 0);
        }
    }

    public static function stalledCases(): array
    {
        return [['old'], ['recent'], ['queued_job'], ['writes']];
    }

    #[DataProvider('stalledCases')]
    public function test_stalled_resolution(string $case): void
    {
        $rfq = $this->rfq();
        config(['erp.writes_enabled' => $case === 'writes']);
        $time = $case === 'recent' ? now()->subMinutes(20) : now()->subHours(3);
        $id = DB::table('erp_rfq_sync_runs')->insertGetId(['sourcing_request_id' => $rfq->id, 'status' => 'processing', 'created_at' => $time, 'updated_at' => $time]);
        if ($case === 'queued_job') {
            DB::table('jobs')->insert(['queue' => 'erp', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);
        }
        app(ErpController::class)->resolveStalled($this->requestFor([]), $id);
        $this->assertDatabaseHas('erp_rfq_sync_runs', ['id' => $id, 'status' => $case === 'old' ? 'failed' : 'processing']);
        $this->assertDatabaseCount('erp_run_resolutions', $case === 'old' ? 1 : 0);
    }
}
