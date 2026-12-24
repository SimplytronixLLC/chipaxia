<?php

use App\Models\Part;
use Inertia\Testing\AssertableInertia;

test('a Simplytronix export imports parts only', function () {
    $file = tempnam(sys_get_temp_dir(), 'parts');
    file_put_contents($file, implode("\n", [
        '"product_key","manufacturer","category","description","lifecycle_status"',
        '"u188","M5Stack","Power Management Modules","'.str_repeat('x', 400).'","NULL"',
        '"LT3572EUF#TRPBF","Analog Devices","Gate Drivers","2"" driver \\","obsolete"',
    ]));

    $this->artisan('chipaxia:import-parts', ['file' => $file])->assertSuccessful();

    expect(Part::count())->toBe(2)
        ->and(Part::where('part_number', 'U188')->value('lifecycle_status'))->toBe('active')
        ->and(Part::where('part_number', 'LT3572EUF#TRPBF')->value('lifecycle_status'))->toBe('obsolete');

    unlink($file);
});

test('a database dump imports without MySQL', function () {
    $file = tempnam(sys_get_temp_dir(), 'dump').'.sql';
    file_put_contents($file, <<<'SQL'
    CREATE TABLE `cached_products` (`id` int);
    INSERT INTO `cached_products` (`id`, `product_key`, `manufacturer`, `category`, `description`, `raw_data`) VALUES
    (1, 'u188', 'M5Stack', 'Modules', 'It\'s a (test), with; 2" driver', NULL),
    (2, 'ABC-1', 'Acme', 'Gate Drivers', NULL, '{\"LifecycleStatus\": \"Obsolete\"}');
    SQL);

    $this->artisan('chipaxia:import-parts', ['file' => $file])->assertSuccessful();

    expect(Part::count())->toBe(2)
        ->and(Part::where('part_number', 'U188')->value('description'))->toBe('It\'s a (test), with; 2" driver')
        ->and(Part::where('part_number', 'ABC-1')->value('lifecycle_status'))->toBe('obsolete');

    unlink($file);
});

test('the catalog is paginated', function () {
    foreach (range(1, 30) as $n) {
        Part::create(['part_number' => "PN-{$n}", 'manufacturer' => 'Acme', 'category' => 'Test', 'description' => '']);
    }

    foreach (['lifecycle', 'part_number', 'stock', 'price'] as $sort) {
        $this->get("/catalog?sort={$sort}&page=2")
            ->assertInertia(fn (AssertableInertia $page) => $page->has('parts.data', 5)->where('parts.total', 30));
    }
});
