<?php

namespace Tests\Feature;

use App\Models\StockSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStockBulkTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_decisions_preserve_lots_and_skip_processed_rows(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $vendor = User::factory()->create();
        $vendor->forceFill(['account_type' => 'distributor', 'account_status' => 'approved'])->save();
        $make = function ($price, $qty) use ($vendor) {
            $row = new StockSubmission(['part_number' => 'BULK-TEST', 'manufacturer' => 'TI', 'quantity' => $qty, 'unit_price' => $price, 'date_code' => '26+']);
            $row->user()->associate($vendor);
            $row->save();

            return $row;
        };
        $a = $make(2.65, 100);
        $b = $make(2.70, 200);
        $c = $make(null, 300);
        $d = $make(3, 400);
        $payload = ['ids' => [$a->id, $b->id, $c->id], 'status' => 'approved'];
        $this->actingAs($vendor)->post('/admin/submissions/bulk', $payload)->assertForbidden();
        $this->actingAs($admin)->postJson('/admin/submissions/bulk', ['ids' => [$a->id, $a->id], 'status' => 'approved'])->assertUnprocessable();
        $this->post('/admin/submissions/bulk', $payload)->assertRedirect()->assertSessionHasNoErrors();
        foreach ([$a, $b, $c] as $row) {
            $this->assertDatabaseHas('stock_submissions', ['id' => $row->id, 'status' => 'approved']);
        }
        foreach ([[$a, 2.65, 100], [$b, 2.70, 200]] as [$row, $price, $qty]) {
            $this->assertDatabaseHas('stock_offers', ['lot_code' => 'SUB-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT), 'unit_price' => $price, 'quantity' => $qty]);
        }
        $this->post('/admin/submissions/bulk', $payload)->assertRedirect();
        $this->post('/admin/submissions/bulk', ['ids' => [$a->id, $d->id], 'status' => 'rejected'])->assertRedirect();
        $this->assertDatabaseHas('stock_submissions', ['id' => $a->id, 'status' => 'approved']);
        $this->assertDatabaseHas('stock_submissions', ['id' => $d->id, 'status' => 'rejected']);
        $this->assertDatabaseCount('stock_offers', 2);
    }
}
