<?php

use App\Services\Medhoryn\ContactNormalizer;

it('normalizes valid contacts and rejects invalid addresses', function () {
    $service = new ContactNormalizer;
    expect($service->normalize(' Sales@Example.com '))->toBe(['email' => 'sales@example.com', 'domain' => 'example.com']);
    expect($service->normalize('invalid'))->toBeNull();
});

it('maps reordered spreadsheet headers', function () {
    expect((new ContactNormalizer)->mapHeaders(['Company Name', 'Work Email', 'Contact Person']))
        ->toBe(['company' => 0, 'email' => 1, 'name' => 2]);
});
