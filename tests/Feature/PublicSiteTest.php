
<?php

use App\Mail\InquiryMail;
use App\Models\Part;
use App\Models\StockOffer;
use App\Support\ChipaxiaPresenter;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

test('surplus search never returns hidden lots', function () {
    $part = Part::create([
        'part_number' => 'ABC123',
        'manufacturer' => 'Acme',
        'category' => 'Test',
        'description' => '',
    ]);

    StockOffer::create([
        'part_id' => $part->id,
        'lot_code' => 'HIDDEN-1',
        'supplier_code' => 'S1',
        'source_type' => 'oem_excess',
        'quantity' => 5,
        'unit_price' => 1,
        'is_active' => false,
    ]);

    foreach (['HIDDEN', 'S1', 'ABC123'] as $term) {
        $this->get('/surplus?q='.$term)
            ->assertInertia(fn (Assert $page) => $page->has('offers', 0));
    }
});

test('the contact form emails the public address', function () {
    Mail::fake();

    $this->post('/contact', [
        'name' => 'Jane',
        'email' => 'jane@example.com',
        'message' => 'Hello',
    ])->assertSessionHasNoErrors();

    Mail::assertSent(
        InquiryMail::class,
        fn (InquiryMail $mail) => $mail->hasTo(config('chipaxia.info_email'))
    );
});

test('a new rfq sends an alert', function () {
    Mail::fake();

    $this->post('/rfq', [
        'contact_name' => 'Jane',
        'contact_email' => 'jane@example.com',
        'company' => 'Example Co',
        'country_code' => 'US',
        'part_number' => 'ABC123',
        'quantity' => 10,
        'urgency' => 'standard',
        'lifecycle_need' => 'eol',
    ])->assertSessionHasNoErrors();

    Mail::assertSent(
        InquiryMail::class,
        fn (InquiryMail $mail) => $mail->hasTo(config('chipaxia.rfq_email'))
    );
});

test('distributor service rows are not shown in specs', function () {
    $part = Part::create([
        'part_number' => 'SPEC1',
        'manufacturer' => 'Acme',
        'category' => 'X',
        'description' => '',
        'lifecycle_status' => 'active',
        'specifications' => [
            'DigiKey Programmable' => 'Not Verified',
            'RAM Size' => '1K x 8',
        ],
    ]);

    expect(ChipaxiaPresenter::part($part)['specifications'])
        ->toBe(['RAM Size' => '1K x 8']);
});
