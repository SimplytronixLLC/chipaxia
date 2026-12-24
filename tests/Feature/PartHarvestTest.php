<?php

use App\Models\HarvestLog;
use App\Models\HarvestSearch;
use App\Models\Part;
use App\Models\PartCandidate;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function fakeMouser(): void
{
    Sleep::fake();
    config(['harvest.mouser_key' => 'test-key']);
    HarvestSearch::query()->delete();
    HarvestSearch::create(['keyword' => 'TPS', 'manufacturer' => 'Texas Instruments']);
    Http::fake(['api.mouser.com/api/v2/search/manufacturerlist*' => Http::response([
        'Errors' => [],
        'MouserManufacturerList' => ['ManufacturerList' => [['ManufacturerName' => 'Texas Instruments']]],
    ]), 'api.mouser.com/*' => Http::response([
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

function harvestAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();

    return $admin;
}

test('an admin can add a search and run it by hand', function () {
    fakeMouser();
    HarvestSearch::query()->delete();
    $admin = harvestAdmin();

    $this->actingAs($admin)->post('/admin/harvest', ['category' => 'Regulators'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post('/admin/harvest/run')->assertSessionHasNoErrors();

    // A category on its own is also used as the search words.
    expect(HarvestSearch::sole()->keyword)->toBe('Regulators')
        ->and(HarvestLog::sole()->part_numbers)->toBe(['TPS1']);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/search/keyword?'));
});

test('the daily limit covers manual runs', function () {
    fakeMouser();
    config(['harvest.daily_calls' => 1]);
    $admin = harvestAdmin();

    $this->actingAs($admin)->post('/admin/harvest/run')->assertSessionHasNoErrors();
    $this->actingAs($admin)->post('/admin/harvest/run')->assertSessionHasErrors('harvest');

    // The manufacturer list, then one search.
    Http::assertSentCount(2);
});

test('only admins can use data collection', function () {
    $this->actingAs(User::factory()->create())->post('/admin/harvest/run')->assertForbidden();
});

test('a part listed under another spelling of the maker is not queued', function () {
    fakeMouser();
    Part::create(['part_number' => 'TPS1', 'manufacturer' => 'Texas Instruments Inc.', 'category' => 'Test', 'description' => '']);

    $this->artisan('chipaxia:harvest', ['--calls' => 1])->assertSuccessful();

    expect(PartCandidate::count())->toBe(0);
});

test('a maker name is matched to the spelling Mouser uses', function () {
    fakeMouser();
    HarvestSearch::query()->update(['manufacturer' => 'Texas Instruments Inc']);

    $this->artisan('chipaxia:harvest', ['--calls' => 1])->assertSuccessful();

    Http::assertSent(fn ($request) => ($request['SearchByKeywordMfrNameRequest']['manufacturerName'] ?? null) === 'Texas Instruments');
});
