<?php

use App\Models\Part;
use App\Models\PartEnrichment;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function listedPart(string $manufacturer = 'Texas Instruments'): Part
{
    return Part::create(['part_number' => 'LM317T', 'manufacturer' => $manufacturer, 'category' => 'Regulators', 'description' => '']);
}

test('a part in the catalog opens its catalog page', function () {
    $part = listedPart();

    $this->post('/parts/search', ['mpn' => ' lm317t '])->assertRedirect("/catalog/{$part->id}");

    expect(PartEnrichment::count())->toBe(0);
});

test('a number from several makers opens the catalog list', function () {
    listedPart();
    listedPart('STMicroelectronics');

    $this->post('/parts/search', ['mpn' => 'LM317T'])->assertRedirect('/catalog?q=LM317T');
});

test('an unlisted part is recorded and no job is queued', function () {
    Queue::fake();

    $this->post('/parts/search', ['mpn' => 'XYZ123'])->assertRedirect('/parts/xyz123');
    $this->post('/parts/search', ['mpn' => 'XYZ123'])->assertRedirect('/parts/xyz123');

    Queue::assertNothingPushed();
    expect(PartEnrichment::sole()->search_hits)->toBe(2);
    $this->get('/parts/xyz123')->assertInertia(fn (Assert $page) => $page->where('part.mpn', 'XYZ123')->missing('part.status'));
});

test('a search without letters or digits is refused', function () {
    $this->post('/parts/search', ['mpn' => '###'])->assertSessionHasErrors('mpn');
});

test('similar numbers get separate pages', function () {
    foreach (['MAX232', 'MAX232+'] as $mpn) {
        $this->post('/parts/search', ['mpn' => $mpn]);
    }

    $slugs = PartEnrichment::orderBy('id')->pluck('slug', 'mpn');

    expect($slugs['MAX232'])->toBe('max232')
        ->and($slugs['MAX232+'])->not->toBe('max232');
    $this->post('/parts/search', ['mpn' => 'MAX232+'])->assertRedirect('/parts/'.$slugs['MAX232+']);
});
