<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VendorPurchasingTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_vendor_purchasing_lifecycle(): void
    {
        config([
            'erp.enabled' => false,
            'erp.writes_enabled' => false,
            'vendor.rfq_email_enabled' => false,
            'mail.default' => 'array',
        ]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $vendor = User::factory()->create();
        $vendor->forceFill([
            'account_type' => 'distributor',
            'account_status' => 'approved',
        ])->save();

        $other = User::factory()->create();
        $other->forceFill([
            'account_type' => 'stockist',
            'account_status' => 'approved',
        ])->save();

        $rfq = DB::table('sourcing_requests')->insertGetId([
            'reference' => 'TEST-PURCHASE-001',
            'contact_name' => 'Test Customer',
            'contact_email' => 'customer@example.test',
            'company' => 'Test Customer Company',
            'part_number' => 'STM32F103C8T6',
            'manufacturer' => 'STMicroelectronics',
            'quantity' => 1000,
            'urgency' => 'standard',
            'country_code' => 'US',
            'status' => 'open',
            'notes' => 'TEST ONLY',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('erp_supplier_mappings')->insert([
            'supplier_reference' => 'TEST-VENDOR-001',
            'erp_supplier_id' => 999001,
            'erp_supplier_code' => 'TEST-SUP-001',
            'supplier_name' => 'Synthetic Test Supplier',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mapping = [
            'user_id' => $vendor->id,
            'supplier_reference' => 'TEST-VENDOR-001',
        ];

        $this->actingAs($vendor)
            ->post('/admin/vendor-network/link', $mapping)
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/admin/vendor-network/link', $mapping)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('vendor_erp_links', 1);

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', [
                'rfq_id' => $rfq,
                'vendor_ids' => [$vendor->id],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $invitation = DB::table('vendor_invitations')
            ->where('user_id', $vendor->id)->value('id');

        $this->actingAs($vendor)
            ->post("/vendor/requirements/{$invitation}/offer", [
                'available_quantity' => 1000,
                'cost' => '2.6500',
                'date_code' => '26+',
                'lead_time' => '7 days',
                'part_condition' => 'Original New',
                'packaging' => 'Tray',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $offer = DB::table('vendor_responses')->first();

        $this->actingAs($vendor)
            ->post("/admin/vendor-network/offers/{$offer->id}/accept", [
                'supplier_reference' => 'TEST-VENDOR-001',
            ])->assertForbidden();

        $this->actingAs($admin)
            ->post("/admin/vendor-network/offers/{$offer->id}/accept", [
                'supplier_reference' => 'TEST-VENDOR-001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vendor_responses', [
            'id' => $offer->id,
            'status' => 'accepted',
        ]);

        $this->assertDatabaseHas('supplier_offer_records', [
            'external_key' => $offer->external_key,
            'currency' => 'USD',
            'unit_cost_scaled' => 26500,
            'sync_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post("/admin/vendor-network/offers/{$offer->id}/accept", [
                'supplier_reference' => 'TEST-VENDOR-001',
            ])->assertStatus(409);

        $this->assertDatabaseCount('supplier_offer_records', 1);

        $orderData = [
            'vendor_response_id' => $offer->id,
            'erp_order_reference' => 'TEST-PO-001',
            'confirmed' => true,
        ];

        $this->actingAs($admin)
            ->post('/admin/vendor-orders', $orderData)
            ->assertStatus(422);

        // Simulate successful ERP synchronization locally.
        // No external ERP request is made.
        DB::table('supplier_offer_records')
            ->where('external_key', $offer->external_key)
            ->update(['sync_status' => 'synced']);

        $this->actingAs($admin)
            ->post('/admin/vendor-orders', $orderData)
            ->assertRedirect()->assertSessionHasNoErrors();

        $order = DB::table('vendor_orders')->first();

        $this->actingAs($other)
            ->post("/vendor/orders/{$order->id}/update", [
                'action' => 'acknowledge',
            ])->assertNotFound();

        $this->actingAs($vendor)
            ->post("/vendor/orders/{$order->id}/update", [
                'action' => 'acknowledge',
            ])->assertRedirect();

        $this->actingAs($vendor)
            ->post("/vendor/orders/{$order->id}/update", [
                'action' => 'ship',
                'carrier' => 'Test Courier',
                'tracking_number' => 'TEST-TRACK-001',
            ])->assertRedirect();

        $this->actingAs($vendor)
            ->post("/vendor/orders/{$order->id}/update", [
                'action' => 'receive',
            ])->assertStatus(409);

        $this->actingAs($admin)
            ->post("/vendor/orders/{$order->id}/update", [
                'action' => 'receive',
            ])->assertRedirect();

        $this->actingAs($admin)
            ->post("/vendor/orders/{$order->id}/update", [
                'action' => 'pass',
            ])->assertRedirect();

        $this->assertDatabaseHas('vendor_orders', [
            'id' => $order->id,
            'status' => 'received',
            'inspection_status' => 'passed',
        ]);

        $invoice = [
            'vendor_order_id' => $order->id,
            'invoice_reference' => 'TEST-INV-001',
            'amount_cents' => 265000,
            'paid_cents' => 100000,
            'due_date' => now()->addDays(30)->format('Y-m-d'),
            'confirmed' => true,
        ];

        $this->actingAs($vendor)
            ->post('/admin/vendor-finance', $invoice)
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/admin/vendor-finance', $invoice)
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vendor_finance_records', [
            'invoice_reference' => 'TEST-INV-001',
            'amount_cents' => 265000,
            'paid_cents' => 100000,
        ]);

        $invoice['paid_cents'] = 265000;

        $this->actingAs($admin)
            ->post('/admin/vendor-finance', $invoice)
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('vendor_finance_records', 1);

        $this->assertDatabaseHas('vendor_finance_records', [
            'invoice_reference' => 'TEST-INV-001',
            'paid_cents' => 265000,
        ]);

        $this->assertDatabaseCount('vendor_order_events', 7);
        $this->assertDatabaseCount('jobs', 0);
    }
}
