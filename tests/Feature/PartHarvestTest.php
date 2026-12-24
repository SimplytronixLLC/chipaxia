<?php

use App\Models\Part;
use App\Models\PartCandidate;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function fakeMouser(): void
{
    Sleep::fake();
    config([
        'harvest.mouser_key' => 'test-key',
        'harvest.manufacturers' => ['Texas Instruments' => ['TPS']],
    ]);
    Http::fake(['api.mouser.com/*' => Http::response([
        'Errors' => [],
        'SearchResults' => ['NumberOfResult' => 1, 'Parts' => [[
            'ManufacturerPartNumber' => 'tps1',
            'Manufacturer' => 'Texas Instruments',
            'Category' => 'Regulators',
            'Description' => 'LDO',
            'ImagePath' => 'https://example.com/a.jpg',
            'ProductAttributes' => [['AttributeName' => 'Package', 'AttributeValue' => 'SOT-23']],
            'PriceBreaks' => [['Quantity' => 1, 'Price' => '$1.00']],
        ]]],
    ])]);
}

test('the harvester queues new parts once without publishing them', function () {
    fakeMouser();

    $this->artisan('chipaxia:harvest', ['--calls' => 2])->assertSuccessful();

    expect(PartCandidate::count())->toBe(1)
        ->and(PartCandidate::first()->raw_data)->not->toContain('PriceBreaks')
        ->and(Part::count())->toBe(0);
});

test('nothing is called without a key', function () {
    Http::fake();
    config(['harvest.mouser_key' => null]);

    $this->artisan('chipaxia:harvest')->assertFailed();

    Http::assertNothingSent();
});

test('an admin can publish a queued part', function () {
    fakeMouser();
    $this->artisan('chipaxia:harvest', ['--calls' => 1])->assertSuccessful();
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();

    $this->actingAs($admin)
        ->patch('/admin/candidates', ['ids' => [PartCandidate::first()->id], 'status' => 'approved'])
        ->assertRedirect();

    $part = Part::sole();
    expect($part->part_number)->toBe('TPS1')
        ->and($part->data_source)->toBe('mouser')
        ->and($part->package_type)->toBe('SOT-23')
        ->and($part->image_url)->toBe('https://example.com/a.jpg')
        ->and($part->specifications)->toBe(['Package' => 'SOT-23']);
});
