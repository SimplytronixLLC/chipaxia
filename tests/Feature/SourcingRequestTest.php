
<?php

use App\Models\SourcingRequest;
use Inertia\Testing\AssertableInertia as Assert;

function rfqPayload(): array
{
    return [
        'contact_name' => 'Jane Buyer',
        'contact_email' => 'jane@example.com',
        'company' => 'Example Co',
        'country_code' => 'US',
        'part_number' => 'LM2576T-5.0',
        'quantity' => 100,
        'urgency' => 'standard',
        'lifecycle_need' => 'eol',
    ];
}

test('the confirmation page requires a signed link', function () {
    $this->post(route('rfq.store'), rfqPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $reference = SourcingRequest::firstOrFail()->reference;

    $this->get(route('rfq.confirmation', [
        'reference' => $reference,
    ]))->assertForbidden();
});

test('the signed link works and omits private fields', function () {
    $response = $this->post(route('rfq.store'), rfqPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $url = $response->headers->get('Location');

    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Rfq/Confirmation')
        ->where('request.company', 'Example Co')
        ->missing('request.contact_email')
        ->missing('request.contact_name')
        ->missing('request.notes')
        ->missing('request.quotes'));
});

test('rfq submissions are rate limited', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('rfq.store'), rfqPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    $this->post(route('rfq.store'), rfqPayload())
        ->assertTooManyRequests();
});
