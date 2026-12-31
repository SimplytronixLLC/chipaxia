<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VendorNetworkTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_rfq_workflow_and_access_isolation(): void
    {
        config([
            'erp.enabled' => false,
            'erp.writes_enabled' => false,
            'vendor.rfq_email_enabled' => false,
            'mail.default' => 'array',
        ]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $alpha = User::factory()->create();
        $alpha->forceFill([
            'account_type' => 'distributor',
            'account_status' => 'approved',
            'company' => 'Test Vendor Alpha',
        ])->save();

        $beta = User::factory()->create();
        $beta->forceFill([
            'account_type' => 'stockist',
            'account_status' => 'approved',
            'company' => 'Test Vendor Beta',
        ])->save();

        $rfq = DB::table('sourcing_requests')->insertGetId([
            'reference' => 'TEST-VN-0001',
            'contact_name' => 'Test Customer',
            'contact_email' => 'customer@example.test',
            'company' => 'Test Customer Company',
            'part_number' => 'STM32F103C8T6',
            'manufacturer' => 'STMicroelectronics',
            'quantity' => 1000,
            'target_price' => 3.00,
            'urgency' => 'standard',
            'country_code' => 'US',
            'notes' => 'TEST ONLY - Vendor Network',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignment = [
            'rfq_id' => $rfq,
            'vendor_ids' => [$alpha->id, $beta->id],
        ];

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', $assignment)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', $assignment)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('vendor_invitations', 2);

        $a = DB::table('vendor_invitations')
            ->where('user_id', $alpha->id)->value('id');

        $b = DB::table('vendor_invitations')
            ->where('user_id', $beta->id)->value('id');

        $offer = [
            'available_quantity' => 1000,
            'cost' => '2.8500',
            'date_code' => '26+',
            'lead_time' => '7 days',
            'part_condition' => 'Original New',
            'packaging' => 'Tray',
        ];

        $this->actingAs($alpha)
            ->get('/admin/vendor-network')
            ->assertForbidden();

        $this->actingAs($alpha)
            ->post("/vendor/requirements/{$b}/offer", $offer)
            ->assertNotFound();

        $this->actingAs($alpha)
            ->post("/vendor/requirements/{$a}/offer", $offer)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $offer['cost'] = '2.6500';
        $offer['lead_time'] = '10 days';

        $this->actingAs($beta)
            ->post("/vendor/requirements/{$b}/offer", $offer)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($beta)
            ->post("/vendor/requirements/{$b}/offer", $offer)
            ->assertStatus(409);

        $this->assertDatabaseCount('vendor_responses', 2);

        $this->assertDatabaseHas('vendor_responses', [
            'vendor_invitation_id' => $a,
            'status' => 'submitted',
        ]);

        $this->assertDatabaseHas('vendor_responses', [
            'vendor_invitation_id' => $b,
            'status' => 'submitted',
        ]);

        $this->assertDatabaseCount('supplier_offer_records', 0);
        $this->assertDatabaseCount('vendor_orders', 0);
    }
}
