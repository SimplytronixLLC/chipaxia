<?php

use App\Models\StockOffer;
use App\Models\StockSubmission;
use App\Models\User;

test('demo data can be created twice and removed cleanly', function () {
    $this->artisan('chipaxia:demo')->assertSuccessful();
    $this->artisan('chipaxia:demo')->assertSuccessful();

    expect(User::count())->toBe(6)
        ->and(StockOffer::count())->toBe(4)
        ->and(StockSubmission::count())->toBe(2);

    $this->artisan('chipaxia:demo --remove')->assertSuccessful();

    expect(User::count())->toBe(0)
        ->and(StockOffer::count())->toBe(0)
        ->and(StockSubmission::count())->toBe(0);
});
