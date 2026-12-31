<?php

use App\Models\AlternateCandidate;
use App\Models\Part;
use App\Models\Replacement;
use App\Services\AlternateDiscoveryService;
use App\Services\DistributorInventory;
use Illuminate\Support\Facades\DB;

test('IC alternate discovery ranks matching catalog parts without publishing replacements', function () {
    $original = Part::create([
        'part_number' => 'MCU-ORIGINAL',
        'manufacturer' => 'Acme',
        'category' => 'MCU',
        'description' => 'Original microcontroller',
        'package_type' => 'LQFP-48',
        'specifications' => [
            'Core Processor' => 'ARM Cortex-M4',
            'Program Memory Size' => '512 KB',
            'RAM Size' => '64 KB',
            'Speed' => '80 MHz',
            'Number of I/O' => '32',
            'Voltage - Supply (Vcc/Vdd)' => '3.3 V',
            'Connectivity' => 'SPI',
            'Package / Case' => 'LQFP-48',
        ],
    ]);

    $candidate = Part::create([
        'part_number' => 'MCU-CANDIDATE',
        'manufacturer' => 'Other Semiconductor',
        'category' => 'MCU',
        'description' => 'Potential alternate',
        'package_type' => 'LQFP-48',
        'specifications' => [
            'Core Processor' => 'ARM Cortex-M4',
            'Program Memory Size' => '512 KB',
            'RAM Size' => '64 KB',
            'Speed' => '80 MHz',
            'Number of I/O' => '32',
            'Voltage - Supply (Vcc/Vdd)' => '3.3 V',
            'Connectivity' => 'SPI',
            'Package / Case' => 'LQFP-48',
        ],
    ]);

    Part::create([
        'part_number' => 'REGULATOR-1',
        'manufacturer' => 'Other Semiconductor',
        'category' => 'Voltage Regulators',
        'description' => 'Not an MCU',
        'package_type' => 'LQFP-48',
        'specifications' => ['Output Voltage' => '3.3 V'],
    ]);

    $this->artisan('chipaxia:discover-ic-alternates', ['--part' => $original->part_number])
        ->assertSuccessful();

    $alternate = AlternateCandidate::sole();

    expect($alternate->original_part_id)->toBe($original->id)
        ->and($alternate->candidate_part_id)->toBe($candidate->id)
        ->and((float) $alternate->score)->toBe(100.0)
        ->and($alternate->status)->toBe('candidate')
        ->and($alternate->compatibility)->toBe('engineering_review')
        ->and($alternate->matched_specs)->toHaveCount(8)
        ->and(Replacement::count())->toBe(0);
});

test('IC discovery does not rank candidates when no package or comparable specs exist', function () {
    $original = Part::create([
        'part_number' => 'IC-A',
        'manufacturer' => 'Acme',
        'category' => 'Memory',
        'description' => 'Original memory',
        'specifications' => ['Capacity' => '1 Mbit'],
    ]);

    Part::create([
        'part_number' => 'IC-B',
        'manufacturer' => 'Acme Two',
        'category' => 'Memory',
        'description' => 'Unknown memory',
        'specifications' => ['Interface' => 'SPI'],
    ]);

    $this->artisan('chipaxia:discover-ic-alternates', ['--part' => $original->part_number])
        ->assertSuccessful();

    expect(AlternateCandidate::count())->toBe(0);
});

test('ordering variants use fresh permitted inventory without combining distributors', function () {
    config(['harvest.mouser_show_on_site' => true, 'harvest.digikey.show_on_site' => true]);
    $base = ['manufacturer' => 'Texas Instruments', 'category' => 'Gate Drivers', 'description' => 'Test gate driver',
        'specifications' => ['Package / Case' => '8-HVSSOP']];
    $original = Part::create($base + ['part_number' => 'UCC27523DGN']);
    $variant = Part::create($base + ['part_number' => 'UCC27523DGNR']);
    $inventory = app(DistributorInventory::class);
    $inventory->capture($variant, ['_source' => 'Mouser', '_availability' => '1,200 In Stock', '_moq' => '1']);
    $inventory->capture($variant, ['QuantityAvailable' => 900]);
    $service = app(AlternateDiscoveryService::class);
    $row = $service->orderingVariants($original, 1500)[0];
    expect($row['rank'])->toBe(2)->and($row['coverage'])->toBe(1200);
    expect($service->orderingVariants($original, 1000)[0]['rank'])->toBe(1);
    DB::table('distributor_inventory')->update(['checked_at' => now()->subDays(2)]);
    expect($service->orderingVariants($original, 1000)[0]['rank'])->toBe(3);
    config(['harvest.mouser_show_on_site' => false, 'harvest.digikey.show_on_site' => false]);
    expect($service->orderingVariants($original, 1000)[0]['distributor_inventory'])->toBe([]);
});
