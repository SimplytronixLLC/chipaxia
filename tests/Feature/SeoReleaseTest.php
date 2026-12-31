<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Support\PageSeo;
use App\Support\SeoEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SeoReleaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_filters(): void
    {
        $this->withoutVite();
        foreach ([['A-1', 'Alpha', 'Gate Drivers'], ['B-1', 'Beta', 'Amplifiers'], ['B-2', 'Beta', 'Amplifiers']] as [$mpn,$manufacturer,$category]) {
            Part::create(['part_number' => $mpn, 'manufacturer' => $manufacturer, 'category' => $category, 'description' => 'High quality semiconductor for industrial switching applications']);
        }
        foreach (['manufacturers' => 'Beta', 'categories' => 'Amplifiers'] as $type => $name) {
            $this->get('/directory/'.$type.'?q='.$name.'&sort=most')->assertOk()
                ->assertSee('noindex,follow')
                ->assertInertia(fn (AssertableInertia $page) => $page->component('Directory/Index')->where('groups.total', 1)->where('groups.data.0.name', $name)->where('groups.data.0.total', 2));
            $this->get('/directory/'.$type.'?sort=most')->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('groups.data.0.name', $name));
        }
    }

    public function test_directory_layout_and_metadata(): void
    {
        $this->withoutVite();
        Part::create(['part_number' => 'DIR-VALID', 'manufacturer' => 'Directory Test', 'category' => 'Gate Drivers', 'description' => 'High side gate driver for industrial switching applications']);
        foreach (['manufacturers', 'categories', 'manufacturers/Directory%20Test', 'categories/Gate%20Drivers'] as $path) {
            $this->get('/directory/'.$path)->assertOk()
                ->assertSee('directory-fallback')
                ->assertSee('index,follow')
                ->assertSee('rel="canonical"', false)
                ->assertInertia(fn (AssertableInertia $page) => $page->component('Directory/Index')->has('seo'));
        }
        $this->get('/directory/manufacturers/Nonexistent')->assertNotFound();
        $this->get('/directory/manufacturers?page=2')->assertOk()
            ->assertSee(PageSeo::canonicalRoute('seo.directory.index', ['type' => 'manufacturers', 'page' => 2]));
    }

    public function test_catalog_eligibility_and_sitemap_agree(): void
    {
        $this->withoutVite();
        $good = Part::create(['part_number' => 'SEO-VALID', 'manufacturer' => 'SEO Test Manufacturer', 'category' => 'Gate Drivers', 'description' => 'High side gate driver for industrial switching applications']);
        $bad = Part::create(['part_number' => 'SEO-THIN', 'manufacturer' => 'SEO Test Manufacturer', 'category' => 'Gate Drivers', 'description' => 'Unknown']);
        $this->assertTrue(SeoEligibility::allows($good));
        $this->assertFalse(SeoEligibility::allows($bad));
        $this->get('/sitemap.xml')->assertOk()->assertSee('sitemap-products-1.xml');
        $this->get('/sitemap-products-1.xml')->assertOk()->assertSee(route('catalog.show', $good))->assertDontSee(route('catalog.show', $bad));
        $this->get('/sitemap-products-0.xml')->assertNotFound();
        $this->get('/sitemap-static.xml')->assertOk()->assertSee('/directory/manufacturers');
        $this->get('/directory/manufacturers')->assertOk()->assertSee('SEO Test Manufacturer');
        $this->get('/directory/manufacturers/SEO%20Test%20Manufacturer')->assertOk()->assertSee('SEO-VALID')->assertDontSee('SEO-THIN');
        $this->get('/directory/categories/Gate%20Drivers')->assertOk()->assertSee('SEO-VALID');
        $this->get('/catalog/'.$good->id)->assertOk()->assertSee('application/ld+json')->assertSee('index,follow')->assertSee('SEO-VALID');
        $this->get('/catalog/'.$bad->id)->assertOk()->assertSee('noindex,follow');
        $this->artisan('seo:audit', ['--json' => true])->assertSuccessful();
    }
}
