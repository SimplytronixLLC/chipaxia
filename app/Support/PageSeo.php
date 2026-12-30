<?php

namespace App\Support;

use Illuminate\Support\Str;
use App\Models\Part;

class PageSeo
{
    public static function product(Part $part): array
    {
        return [
            'title' => $part->part_number.' | '.$part->manufacturer.' | Chipaxia',
            'description' => Str::limit($part->part_number.' by '.$part->manufacturer.'. '.strip_tags($part->description ?? '').' Request current availability and pricing from Chipaxia.', 160),
            'canonical' => route('catalog.show', ['part' => $part->id]),
            'robots' => SeoEligibility::allows($part) ? 'index,follow' : 'noindex,follow',
        ];
    }

    public static function current(): array
    {
        $route = request()->route()?->getName();
        $part = request()->route('part');
        if ($route === 'catalog.show' && $part instanceof Part) {
            return self::product($part);
        }
        $pages = [
            'home' => ['Semiconductor Sourcing | Chipaxia', 'Source obsolete, EOL and hard-to-find electronic components through Chipaxia. Request current availability and technical alternatives.'],
            'catalog.index' => ['Electronic Components Catalog | Chipaxia', 'Explore semiconductor part numbers, manufacturers, specifications and sourcing options.'],
            'replacements.index' => ['Component Cross References | Chipaxia', 'Explore semiconductor replacement options and engineering review information.'],
            'surplus.index' => ['OEM Excess and Surplus | Chipaxia', 'Explore surplus sourcing opportunities and request current availability.'],
            'model' => ['Sourcing and Verification | Chipaxia', 'Learn about the Chipaxia semiconductor sourcing and verification process.'],
            'contact.create' => ['Contact Chipaxia', 'Contact Chipaxia for electronic component sourcing enquiries.'],
            'rfq.create' => ['Request a Quote | Chipaxia', 'Submit a semiconductor sourcing requirement for current pricing and availability.'],
        ];
        $public = isset($pages[$route]);
        [$title, $description] = $pages[$route] ?? ['Chipaxia', ''];
        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $public ? route($route) : null,
            'robots' => $public && !request()->query() ? 'index,follow' : 'noindex,follow',
        ];
    }
}
