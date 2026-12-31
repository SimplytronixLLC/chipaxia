<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VendorInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_import_and_vendor_recommendations(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        config([
            'erp.enabled' => false,
            'erp.writes_enabled' => false,
            'vendor.rfq_email_enabled' => false,
        ]);

        Mail::fake();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $vendor = User::factory()->create();
        $vendor->forceFill([
            'account_type' => 'distributor',
            'account_status' => 'approved',
            'company' => 'Test Distributor',
        ])->save();

        $pending = User::factory()->create();
        $pending->forceFill([
            'account_type' => 'stockist',
            'account_status' => 'pending',
        ])->save();

        $upload = fn ($content) => UploadedFile::fake()->createWithContent(
            'stock.csv', $content
        );

        $priced = "MPN,Brand,Qty,Cost,DC,Currency\nNE555DR,Texas Instruments,5000,0.15,25+,USD\n";

        $unpriced = "MPN,Brand,Qty,DC\nSTM32F103C8T6,STMicroelectronics,1000,26+\n";

        $blank = "MPN,Brand,Qty,Cost,DC\nLM358DR,Texas Instruments,8500,,26+\n";

        $this->actingAs($pending)
            ->post('/my-stock/import', [
                'file' => $upload($unpriced),
            ])->assertForbidden();

        foreach ([$priced, $unpriced, $blank] as $csv) {
            $this->actingAs($vendor)
                ->post('/my-stock/import', [
                    'file' => $upload($csv),
                ])->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('stock_submissions', 3);

        $this->assertDatabaseHas('stock_submissions', [
            'part_number' => 'STM32F103C8T6',
            'quantity' => 1000,
            'unit_price' => null,
        ]);

        $this->assertDatabaseHas('stock_submissions', [
            'part_number' => 'LM358DR',
            'unit_price' => null,
        ]);

        $this->assertDatabaseHas('stock_submissions', [
            'part_number' => 'NE555DR',
            'unit_price' => 0.15,
        ]);

        $this->actingAs($vendor)
            ->post('/my-stock', [
                'part_number' => 'TPS5430DDAR',
                'manufacturer' => 'Texas Instruments',
                'quantity' => 2500,
            ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stock_submissions', [
            'part_number' => 'TPS5430DDAR',
            'unit_price' => null,
        ]);

        $invalidFiles = [
            "MPN,Brand,Qty,Cost,Currency\nTEST,STMicroelectronics,100,200,INR\n",

            "MPN,Brand,Qty\nTEST,STMicroelectronics,-100\n",

            "MPN,Brand,Qty,Cost\nTEST,STMicroelectronics,100,-2.65\n",

            "MPN,Brand\nTEST,STMicroelectronics\n",

            "MPN,Brand,Qty\nTEST,STMicroelectronics,100\nINVALID,STMicroelectronics,-1\n",

            "MPN,part_number,Brand,Qty\nTEST,TEST,STMicroelectronics,100\n",
        ];

        foreach ($invalidFiles as $content) {
            $this->actingAs($vendor)
                ->postJson('/my-stock/import', [
                    'file' => $upload($content),
                ])->assertUnprocessable()
                ->assertJsonValidationErrors('file');

            $this->assertDatabaseCount('stock_submissions', 4);
        }

        // Separate price lots must remain independent.
        $this->actingAs($vendor)
            ->post('/my-stock/import', [
                'file' => $upload("MPN,Brand,Qty,Cost,DC\nTEST,STMicroelectronics,100,2.65,26+\nTEST,STMicroelectronics,200,2.70,26+\n"),
            ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stock_submissions', [
            'part_number' => 'TEST',
            'manufacturer' => 'STMicroelectronics',
            'quantity' => 100,
            'unit_price' => 2.65,
            'date_code' => '26+',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('stock_submissions', [
            'part_number' => 'TEST',
            'manufacturer' => 'STMicroelectronics',
            'quantity' => 200,
            'unit_price' => 2.70,
            'date_code' => '26+',
            'status' => 'pending',
        ]);

        $this->assertDatabaseCount('stock_submissions', 6);

        // Remove these test-only pending submissions before
        // continuing the existing recommendation scenario.
        DB::table('stock_submissions')
            ->where('part_number', 'TEST')
            ->delete();

        $submission = DB::table('stock_submissions')
            ->where('part_number', 'STM32F103C8T6')
            ->first();

        $this->actingAs($vendor)
            ->patch("/admin/submissions/{$submission->id}", [
                'status' => 'approved',
            ])->assertForbidden();

        $this->actingAs($admin)
            ->patch("/admin/submissions/{$submission->id}", [
                'status' => 'approved',
            ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stock_submissions', [
            'id' => $submission->id,
            'status' => 'approved',
            'unit_price' => null,
        ]);

        $this->assertDatabaseCount('stock_offers', 0);

        $rfq = DB::table('sourcing_requests')->insertGetId([
            'reference' => 'TEST-INVENTORY-001',
            'contact_name' => 'Test Customer',
            'contact_email' => 'customer@example.test',
            'company' => 'Confidential Test Customer',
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

        $url = "/admin/vendor-network/recommend?rfq_id={$rfq}";

        $this->actingAs($vendor)
            ->getJson($url)
            ->assertForbidden();

        $this->actingAs($admin)
            ->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'matches')
            ->assertJsonPath('matches.0.id', $vendor->id)
            ->assertJsonPath('matches.0.reported_quantity', 1000)
            ->assertJsonPath('matches.0.historical_offers', 0);

        Mail::fake();

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', [
                'rfq_id' => $rfq,
                'vendor_ids' => [$vendor->id, $pending->id],
            ])->assertStatus(422);

        $this->assertDatabaseCount('vendor_invitations', 0);

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', [
                'rfq_id' => $rfq,
                'vendor_ids' => [$vendor->id],
            ])->assertRedirect()
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();

        $invitation = DB::table('vendor_invitations')
            ->where('user_id', $vendor->id)->value('id');

        $offer = [
            'available_quantity' => 1000,
            'cost' => '2.6500',
            'date_code' => '26+',
            'lead_time' => '7 days',
            'part_condition' => 'Original New',
        ];

        foreach ([null, '0', '-1'] as $cost) {
            $this->actingAs($vendor)
                ->postJson(
                    "/vendor/requirements/{$invitation}/offer",
                    array_replace($offer, ['cost' => $cost])
                )->assertUnprocessable();
        }

        $this->assertDatabaseCount('vendor_responses', 0);

        $this->actingAs($vendor)
            ->post(
                "/vendor/requirements/{$invitation}/offer",
                $offer
            )->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'matches')
            ->assertJsonPath('matches.0.historical_offers', 1)
            ->assertJsonPath('matches.0.reported_quantity', 1000);

        DB::table('vendor_responses')->update([
            'created_at' => now()->subDays(91),
        ]);

        $this->actingAs($admin)
            ->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'matches')
            ->assertJsonPath('matches.0.historical_offers', 0);

        $vendor->forceFill([
            'account_status' => 'pending',
        ])->save();

        $this->actingAs($admin)
            ->getJson($url)
            ->assertOk()
            ->assertJsonCount(0, 'matches');

        $this->assertDatabaseCount('jobs', 0);

        Mail::assertNothingSent();
    }
}
