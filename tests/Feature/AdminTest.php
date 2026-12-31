<?php

use App\Models\Part;
use App\Models\StockOffer;
use App\Models\User;
use Illuminate\Http\UploadedFile;

function admin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_admin' => true])->save();

    return $user;
}

function part(): Part
{
    return Part::create([
        'part_number' => 'ABC123', 'manufacturer' => 'Acme',
        'category' => 'Test', 'description' => '',
    ]);
}

test('ordinary users cannot open the admin area', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
});

test('admins can open every admin page', function () {
    $this->actingAs(admin());

    foreach (['/admin', '/admin/parts', '/admin/surplus', '/admin/replacements', '/admin/rfqs'] as $url) {
        $this->get($url)->assertOk();
    }
});

test('public pages still load', function () {
    foreach (['/', '/catalog', '/surplus', '/replacements', '/rfq', '/model'] as $url) {
        $this->get($url)->assertOk();
    }
});

test('an admin can add a part without category or description', function () {
    $this->actingAs(admin())->post('/admin/parts', [
        'part_number' => 'xyz9', 'manufacturer' => 'Acme', 'lifecycle_status' => 'eol',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Part::where('part_number', 'XYZ9')->exists())->toBeTrue();
});

test('a promoted market check stays private and anonymous', function () {
    $this->actingAs(admin())->post('/admin/sourcing-logs', [
        'part_id' => part()->id, 'vendor_name' => 'DigiKey', 'channel' => 'distributor',
        'status' => 'found', 'quoted_qty' => 10, 'unit_price' => 1.5, 'promote_to_surplus' => true,
    ])->assertSessionHasNoErrors();

    $offer = StockOffer::firstOrFail();
    expect($offer->is_active)->toBeFalse()
        ->and($offer->is_verified)->toBeFalse()
        ->and($offer->supplier_code)->not->toContain('DIGIKEY');
    $this->get("/surplus/{$offer->id}")->assertNotFound();
});

test('csv import creates parts and unverified lots', function () {
    $this->actingAs(admin());

    $upload = fn (string $type, string $csv) => $this->post('/admin/imports', [
        'type' => $type,
        'file' => UploadedFile::fake()->createWithContent('data.csv', $csv),
    ])->assertRedirect();

    $upload('parts', "part_number,manufacturer\nABC123,Acme\n");
    $upload('surplus', "part_number,lot_code,supplier_code,source_type,quantity,unit_price\nABC123,L1,S1,oem_excess,5,2\n");

    expect(Part::count())->toBe(1)
        ->and(StockOffer::firstOrFail()->is_verified)->toBeFalse();
});
