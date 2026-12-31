<?php

namespace App\Support;

use App\Models\Part;
use Illuminate\Support\Str;

class PageSeo
{
    /** @param array<string, mixed> $parameters */
    public static function canonicalRoute(string $name, array $parameters = []): string
    {
        return rtrim(config('app.url'), '/').route($name, $parameters, false);
    }

    /** @return array<string, mixed> */
    public static function product(Part $part): array
    {
        return [
            'title' => $part->part_number.' | '.$part->manufacturer.' | Chipaxia',
            'description' => Str::limit($part->part_number.' by '.$part->manufacturer.'. '.strip_tags($part->description ?? '').' Request current availability and pricing from Chipaxia.', 160),
            'canonical' => self::canonicalRoute('catalog.show', ['part' => $part->id]),
            'robots' => SeoEligibility::allows($part) ? 'index,follow' : 'noindex,follow',
        ];
    }

    /** @return array<string, mixed> */
    public static function structuredData(): array
    {
        $part = request()->route('part');
        if (request()->route()?->getName() === 'catalog.show' && $part instanceof Part && SeoEligibility::allows($part)) {
            $url = self::canonicalRoute('catalog.show', ['part' => $part->id]);

            return [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Product',
                        '@id' => $url.'#product',
                        'url' => $url,
                        'name' => $part->part_number.' - '.$part->manufacturer,
                        'mpn' => $part->part_number,
                        'description' => strip_tags($part->description ?? ''),
                        'manufacturer' => ['@type' => 'Organization', 'name' => $part->manufacturer],
                    ],
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => self::canonicalRoute('home')],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Catalog', 'item' => self::canonicalRoute('catalog.index')],
                            ['@type' => 'ListItem', 'position' => 3, 'name' => $part->part_number, 'item' => $url],
                        ],
                    ],
                ],
            ];
        }
        if (request()->route()?->getName() === 'home') {
            return ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Chipaxia', 'url' => self::canonicalRoute('home')];
        }

        return [];
    }

    /** @return array<string, mixed> */
    public static function current(): array
    {
        $route = request()->route()?->getName();
        $part = request()->route('part');
        if ($route === 'catalog.show' && $part instanceof Part) {
            return self::product($part);
        }
        if (in_array($route, ['seo.directory.index', 'seo.directory.show'], true)) {
            $type = (string) request()->route('type');
            $name = request()->route('name');
            $name = $name === null ? null : (string) $name;
            $parameters = ['type' => $type];
            if ($name !== null) {
                $parameters['name'] = $name;
            }
            $filtered = request()->hasAny(['q', 'sort']);
            if (! $filtered && request()->integer('page', 1) > 1) {
                $parameters['page'] = request()->integer('page');
            }

            return [
                'title' => ($name !== null ? $name.' electronic components' : ucfirst($type).' directory').' | Chipaxia',
                'description' => $name !== null ? 'Explore '.$name.' component specifications and request current sourcing availability.' : 'Browse Chipaxia electronic components by '.$type.'.',
                'canonical' => self::canonicalRoute($route, $parameters),
                'robots' => $filtered ? 'noindex,follow' : 'index,follow',
            ];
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
            'canonical' => $public ? self::canonicalRoute($route) : null,
            'robots' => $public && ! request()->query() ? 'index,follow' : 'noindex,follow',
        ];
    }
}
