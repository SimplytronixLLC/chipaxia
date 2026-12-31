<?php

namespace Tests\Feature;

use App\Mail\InquiryMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VendorNotificationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_vendor_notification_safety(): void
    {
        config([
            'erp.enabled' => false,
            'erp.writes_enabled' => false,
            'vendor.rfq_email_enabled' => true,
        ]);

        Mail::fake();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $vendor = User::factory()->create([
            'email' => 'vendor@example.test',
        ]);

        $vendor->forceFill([
            'account_type' => 'distributor',
            'account_status' => 'approved',
        ])->save();

        $rfq = DB::table('sourcing_requests')->insertGetId([
            'reference' => 'TEST-NOTIFY-001',
            'contact_name' => 'Confidential Customer',
            'contact_email' => 'customer@example.test',
            'company' => 'Confidential Company',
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

        $data = [
            'rfq_id' => $rfq,
            'vendor_ids' => [$vendor->id],
        ];

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Mail::assertSent(
            InquiryMail::class,
            function ($mail) use ($vendor) {
                return $mail->hasTo($vendor->email)
                    && ! str_contains(
                        $mail->render(),
                        'Confidential Customer'
                    )
                    && ! str_contains(
                        $mail->render(),
                        'customer@example.test'
                    )
                    && ! str_contains(
                        $mail->render(),
                        'Confidential Company'
                    );
            }
        );

        Mail::assertSentCount(1);

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', $data)
            ->assertRedirect();

        Mail::assertSentCount(1);

        $this->assertDatabaseCount('vendor_invitations', 1);

        $unverified = User::factory()->unverified()->create();

        $unverified->forceFill([
            'account_type' => 'stockist',
            'account_status' => 'approved',
        ])->save();

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', [
                'rfq_id' => $rfq,
                'vendor_ids' => [$unverified->id],
            ])->assertRedirect();

        Mail::assertSentCount(1);

        config(['vendor.rfq_email_enabled' => false]);

        $other = User::factory()->create();

        $other->forceFill([
            'account_type' => 'distributor',
            'account_status' => 'approved',
        ])->save();

        $this->actingAs($admin)
            ->post('/admin/vendor-network/invite', [
                'rfq_id' => $rfq,
                'vendor_ids' => [$other->id],
            ])->assertRedirect();

        Mail::assertSentCount(1);

        $this->assertDatabaseCount('vendor_invitations', 3);
        $this->assertDatabaseCount('jobs', 0);
    }
}
