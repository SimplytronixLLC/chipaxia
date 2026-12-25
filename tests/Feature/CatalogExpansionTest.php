<?php

use App\Models\Part;
use App\Models\StockOffer;
use App\Jobs\ExpandCatalogMpn;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

function expansionFake(array $makers = ['Acme']): void
{
    Sleep::fake();
    config(['harvest.mouser_key'=>'test', 'harvest.daily_calls'=>100, 'harvest.mouser_show_on_site'=>true]);
    Http::preventStrayRequests();
    Http::fake(['api.mouser.com/*'=>Http::response(['Errors'=>[], 'SearchResults'=>['Parts'=>array_map(fn ($maker)=>[
        'ManufacturerPartNumber'=>'TEST123', 'Manufacturer'=>$maker, 'Category'=>'Regulators', 'Description'=>'Test regulator',
        'ProductAttributes'=>[['AttributeName'=>'Package / Case','AttributeValue'=>'SOT-23'],['AttributeName'=>'Stock','AttributeValue'=>'1000']],
        'Availability'=>'1000 In Stock', 'PriceBreaks'=>[['Quantity'=>1,'Price'=>'1.00']],
    ], $makers)]] )]);
}

test('expansion preview never imports and explicit import is idempotent', function () {
    expansionFake();
    $this->artisan('chipaxia:lookup-mpn', ['mpn'=>'TEST123','--source'=>'mouser'])->assertSuccessful();
    expect(Part::count())->toBe(0);
    $this->artisan('chipaxia:lookup-mpn', ['mpn'=>'TEST123','--source'=>'mouser','--import'=>true])->assertSuccessful();
    $this->artisan('chipaxia:lookup-mpn', ['mpn'=>'test123','--source'=>'mouser','--import'=>true])->assertSuccessful();
    expect(Part::sole()->specifications)->toBe(['Package / Case'=>'SOT-23'])
        ->and(StockOffer::count())->toBe(0);
    Http::assertSentCount(2);
});

test('expansion refuses ambiguous manufacturer identities', function () {
    expansionFake(['Acme','Other Maker']);
    $this->artisan('chipaxia:lookup-mpn', ['mpn'=>'TEST123','--source'=>'mouser','--import'=>true])->assertFailed();
    expect(Part::count())->toBe(0);
});

test('expansion refuses publication without permission', function () {
    expansionFake();
    config(['harvest.mouser_show_on_site'=>false]);
    $this->artisan('chipaxia:lookup-mpn', ['mpn'=>'TEST123','--source'=>'mouser','--import'=>true])->assertFailed();
    expect(Part::count())->toBe(0);
});

test('expansion rejects partial matches', function () {
    expansionFake();
    $this->artisan('chipaxia:lookup-mpn', ['mpn'=>'TEST12','--source'=>'mouser','--import'=>true])->assertFailed();
    expect(Part::count())->toBe(0);
});

test('missing search admission is deduplicated and bounded', function () {
    Queue::fake();
    config(['queue.default'=>'database','queue.connections.database.retry_after'=>240,'harvest.catalog_expansion.enabled'=>true,'harvest.catalog_expansion.daily_requests'=>1]);
    Cache::forget('catalog-expansion:daily:'.now()->toDateString());
    Cache::forget(ExpandCatalogMpn::key('MISSING123'));
    Cache::forget(ExpandCatalogMpn::key('MISSING456'));
    $this->get('/catalog?q=MISSING123')->assertOk();
    $this->get('/catalog?q=missing123')->assertOk();
    $this->get('/catalog?q=MISSING456')->assertOk();
    Queue::assertPushed(ExpandCatalogMpn::class, 1);
    $this->assertDatabaseCount('catalog_expansion_requests', 1);
});
