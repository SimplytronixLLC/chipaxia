<?php

use App\Models\HarvestLog;
use App\Models\HarvestSearch;
use App\Models\Part;
use App\Models\PartCandidate;
use App\Models\User;
use App\Services\CatalogImportService;
use App\Services\DatasheetReader;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function fakeMouser(): void
{
    Sleep::fake();
    config(['harvest.mouser_key' => 'test-key']);
    HarvestSearch::query()->delete();
    HarvestSearch::create(['keyword' => 'TPS', 'manufacturer' => 'Texas Instruments']);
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

    Http::assertSentCount(1);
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

test('the manufacturer on a search filters the keyword results', function () {
    fakeMouser();
    HarvestSearch::query()->update(['manufacturer' => 'Micron']);

    $this->artisan('chipaxia:harvest', ['--calls' => 1])->assertSuccessful();

    expect(PartCandidate::count())->toBe(0);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/search/keyword?'));
});

test('a part cannot be published until it has a spec', function () {
    $admin = harvestAdmin();
    $candidate = PartCandidate::create([
        'source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A1',
        'raw_data' => json_encode(['ProductAttributes' => [['AttributeName' => 'Packaging', 'AttributeValue' => 'Reel']]]),
    ]);
    $publish = ['ids' => [$candidate->id], 'status' => 'approved'];

    $this->actingAs($admin)->patch('/admin/candidates', $publish);
    expect(Part::count())->toBe(0)->and($candidate->fresh()->status)->toBe('pending');

    $this->actingAs($admin)->post("/admin/candidates/{$candidate->id}/specs", ['specs' => 'Core: 8051']);
    $this->actingAs($admin)->patch('/admin/candidates', $publish);

    expect(Part::sole()->specifications)->toBe(['Core' => '8051']);
});

test('datasheet values are suggested, not saved as specs', function () {
    Http::fake(['example.com/*' => Http::response('%PDF-1.7 test')]);
    Process::fake(['*' => Process::result("Supply voltage range 2.7 V to 5.5 V\nRuns at 25 MHz or 50 MHz\n64 KB of flash memory")]);
    $candidate = PartCandidate::create([
        'source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A1',
        'raw_data' => json_encode(['DataSheetUrl' => 'https://example.com/a.pdf']),
    ]);

    $this->actingAs(harvestAdmin())->post("/admin/candidates/{$candidate->id}/datasheet")->assertSessionHasNoErrors();

    $raw = json_decode($candidate->fresh()->raw_data, true);
    // Two clock speeds are ambiguous, so neither is offered.
    expect(array_column($raw['DatasheetSuggestions'], 'value', 'name'))->toBe(['Supply Voltage' => '2.7 V to 5.5 V', 'Flash Memory' => '64 KB'])
        ->and(app(CatalogImportService::class)->candidateSpecs($candidate->fresh()))->toBe([]);
});

test('specs are suggested from the same chip in other packaging', function () {
    Part::create([
        'part_number' => 'ATSAMD20G18A-MU', 'manufacturer' => 'Microchip Technology', 'category' => 'MCU',
        'description' => '', 'specifications' => ['Core' => 'ARM Cortex M0+', 'Packaging' => 'Tray'],
    ]);
    $candidate = PartCandidate::create([
        'source' => 'mouser', 'manufacturer' => 'Microchip Technology / Atmel',
        'part_number' => 'ATSAMD20G18A-MUT', 'raw_data' => '{}',
    ]);

    $suggestions = app(CatalogImportService::class)->siblingSpecs($candidate);

    expect(array_column($suggestions, 'value', 'name'))->toBe(['Core' => 'ARM Cortex M0+']);
});

test('specs named in the description are suggested', function () {
    $found = app(DatasheetReader::class)->suggest('32-bit MCU 256KB Flash 48MHz QFN-48');

    expect(array_column($found, 'value', 'name'))
        ->toBe(['Package' => 'QFN-48', 'Clock Frequency' => '48MHz', 'Flash Memory' => '256KB']);
});

test('DigiKey specs stay private until showing them is approved', function () {
    config(['harvest.digikey.show_on_site' => false]);
    config(['harvest.digikey.client_id' => 'id', 'harvest.digikey.client_secret' => 'secret']);
    Http::fake([
        '*/oauth2/token' => Http::response(['access_token' => 't']),
        '*/search/keyword' => Http::response(['Products' => [[
            'ManufacturerProductNumber' => 'A1', 'Manufacturer' => ['Name' => 'Acme Inc'],
            'Parameters' => [['ParameterText' => 'Core', 'ValueText' => '8051']],
        ]]]),
    ]);
    $candidate = PartCandidate::create(['source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A1', 'raw_data' => '{}']);

    $this->actingAs(harvestAdmin())->post('/admin/candidates/digikey', ['ids' => [$candidate->id]])->assertSessionHasNoErrors();

    $importer = app(CatalogImportService::class);
    expect($importer->candidateSpecs($candidate->fresh()))->toBe([]);

    config(['harvest.digikey.show_on_site' => true]);
    $importer->publishCandidate($candidate->fresh());

    expect(Part::sole()->specifications)->toBe(['Core' => '8051'])
        ->and(Part::sole()->specs_source)->toBe('DigiKey');
});

test('publish all takes every part with specs and matching the search', function () {
    $spec = json_encode(['ProductAttributes' => [['AttributeName' => 'Core', 'AttributeValue' => '8051']]]);

    foreach (['AB1' => $spec, 'AB2' => '{}', 'ZZ9' => $spec] as $number => $raw) {
        PartCandidate::create(['source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => $number, 'raw_data' => $raw]);
    }

    $this->actingAs(harvestAdmin())
        ->patch('/admin/candidates', ['all' => true, 'q' => 'AB', 'status' => 'approved'])
        ->assertSessionHasNoErrors();

    expect(Part::pluck('part_number')->all())->toBe(['AB1'])
        ->and(PartCandidate::where('status', 'pending')->pluck('part_number')->all())->toBe(['AB2', 'ZZ9']);
});

test('the whole queue cannot be rejected at once', function () {
    PartCandidate::create(['source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A1', 'raw_data' => '{}']);

    $this->actingAs(harvestAdmin())
        ->patch('/admin/candidates', ['all' => true, 'status' => 'rejected'])
        ->assertSessionHasErrors('status');

    expect(PartCandidate::sole()->status)->toBe('pending');
});

test('an admin chooses whether DigiKey specs are published within server permissions', function () {
    config(['harvest.mouser_show_on_site' => true, 'harvest.digikey.show_on_site' => false]);
    $candidate = PartCandidate::create([
        'source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A1',
        'category' => 'Microcontrollers', 'description' => '8051 MCU',
        'raw_data' => json_encode([
            'ManufacturerPartNumber' => 'A1', 'Manufacturer' => 'Acme',
            'DigiKey' => ['fetched_at' => now()->toIso8601String(), 'specs' => [
                'Core' => '8051', 'Package' => 'QFN-48', 'Clock Frequency' => '48 MHz',
            ]],
        ]),
    ]);
    $admin = harvestAdmin();
    $publish = fn (bool $include) => $this->actingAs($admin)->patch('/admin/candidates', [
        'ids' => [$candidate->id], 'status' => 'approved', 'include_digikey' => $include,
    ]);

    $publish(true);
    expect(Part::count())->toBe(0)->and($candidate->fresh()->status)->toBe('pending');

    config(['harvest.digikey.show_on_site' => true]);
    $publish(false);
    expect(Part::count())->toBe(0);

    // The opt-out is request-local in production; restore config in this test process.
    config(['harvest.digikey.show_on_site' => true]);
    $publish(true);
    expect(Part::sole()->specs_source)->toBe('DigiKey');
});

test('manual CA approval leaves incomplete evidence pending', function () {
    config(['harvest.mouser_show_on_site' => true, 'harvest.digikey.show_on_site' => true]);
    $candidate = PartCandidate::create([
        'source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A1',
        'raw_data' => json_encode(['DigiKey' => ['specs' => ['Core' => '8051']]]),
    ]);
    $this->actingAs(harvestAdmin())->patch('/admin/candidates', [
        'ids' => [$candidate->id], 'status' => 'approved', 'include_digikey' => true,
    ])->assertRedirect();
    expect(Part::count())->toBe(0)->and($candidate->fresh()->status)->toBe('pending');
});

test('suggestions can be accepted for several parts at once', function () {
    $ids = collect(['A1', 'A2'])->map(fn (string $number) => PartCandidate::create([
        'source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => $number,
        'description' => 'MCU 256KB Flash QFN-48', 'raw_data' => '{}',
    ])->id)->all();

    $this->actingAs(harvestAdmin())->post('/admin/candidates/accept', ['ids' => $ids])->assertSessionHasNoErrors();

    foreach (PartCandidate::all() as $candidate) {
        expect(app(CatalogImportService::class)->candidateSpecs($candidate))
            ->toBe(['Package' => 'QFN-48', 'Flash Memory' => '256KB']);
    }
});

test('the bulk fetch list leaves out parts already looked up', function () {
    PartCandidate::create(['source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A1', 'raw_data' => json_encode(['DigiKey' => ['specs' => []]])]);
    $waiting = PartCandidate::create(['source' => 'mouser', 'manufacturer' => 'Acme', 'part_number' => 'A2', 'raw_data' => '{}']);

    $this->actingAs(harvestAdmin())->get('/admin/candidates')
        ->assertInertia(fn ($page) => $page->where('digikeyQueue', [$waiting->id]));
});

test('a keyword is finished before the next one is started', function () {
    Sleep::fake();
    config(['harvest.mouser_key' => 'test-key']);
    HarvestSearch::query()->delete();
    HarvestSearch::create(['keyword' => 'AAA']);
    HarvestSearch::create(['keyword' => 'BBB']);
    // 60 results make two pages of 50.
    Http::fake(['api.mouser.com/*' => Http::response([
        'SearchResults' => ['NumberOfResult' => 60, 'Parts' => [['ManufacturerPartNumber' => 'X1', 'Manufacturer' => 'Acme']]],
    ])]);

    $this->artisan('chipaxia:harvest', ['--calls' => 3])->assertSuccessful();

    expect(HarvestLog::orderBy('id')->get()->map(fn ($log) => "{$log->label} {$log->page}")->all())
        ->toBe(['AAA 1', 'AAA 2', 'BBB 1']);
});
