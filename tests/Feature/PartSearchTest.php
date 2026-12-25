<?php

use App\Models\Part;

function listed(string $number, string $maker = 'Acme'): Part
{
    return Part::create([
        'part_number' => $number, 'manufacturer' => $maker, 'category' => 'X',
        'description' => '', 'lifecycle_status' => 'active',
    ]);
}

test('a listed part opens its catalog page', function () {
    $part = listed('LM317T');

    $this->post('/parts/search', ['mpn' => ' lm317t '])->assertRedirect("/catalog/{$part->id}");
});

test('a part is never answered with a look-alike number', function () {
    listed('MAX232');

    $this->post('/parts/search', ['mpn' => 'MAX232+'])->assertRedirect(route('rfq.create', ['part' => 'MAX232+']));
});

test('shared and partial numbers open the catalog search', function () {
    listed('LM317T');
    listed('LM317T', 'Other');

    $this->post('/parts/search', ['mpn' => 'LM317T'])->assertRedirect(route('catalog.index', ['q' => 'LM317T']));
    $this->post('/parts/search', ['mpn' => 'LM3'])->assertRedirect(route('catalog.index', ['q' => 'LM3']));
});

test('input without letters or digits is refused', function () {
    $this->post('/parts/search', ['mpn' => '###'])->assertSessionHasErrors('mpn');
});
