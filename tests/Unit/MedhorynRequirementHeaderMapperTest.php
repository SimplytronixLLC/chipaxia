<?php

use App\Services\Medhoryn\RequirementHeaderMapper;

it('recognizes historical requirement fields without assuming ambiguous currency', function () {
    expect((new RequirementHeaderMapper)->map(['MPN', 'MFR', 'Qty', 'RFQ Date', 'Price', 'Quoted Price USD']))
        ->toBe(['part_number' => 0, 'manufacturer' => 1, 'quantity' => 2, 'requirement_date' => 3, 'quoted_price_usd' => 5]);
});
