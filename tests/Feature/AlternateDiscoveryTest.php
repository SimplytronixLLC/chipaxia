<?php

use App\Models\AlternateCandidate;
use App\Models\Part;
use App\Models\Replacement;

test('IC alternate discovery ranks matching catalog parts without publishing replacements', function () {
    $original = Part::create([
        'part_number' => 'MCU-ORIGINAL',
        'manufacturer' => 'Acme',
        'category' => 'MCU',
        'description' => 'Original microcontroller',
        'package_type' => 'LQFP-48',
        'specifications' => [
            'Core' => 'ARM Cortex-M4',
            'Flash Memory' => '512 KB',
            'Supply Voltage' => '3.3 V',
        ],
    ]);

    $candidate = Part::create([
        'part_number' => 'MCU-CANDIDATE',
        'manufacturer' => 'Other Semiconductor',
        'category' => 'MCU',
        'description' => 'Potential alternate',
        'package_type' => 'LQFP-48',
        'specifications' => [
            'Core' => 'ARM Cortex-M4',
            'Flash Memory' => '512 KB',
            'Supply Voltage' => '3.3 V',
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
        ->and($alternate->matched_specs)->toHaveCount(3)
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
