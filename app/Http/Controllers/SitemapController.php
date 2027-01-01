<?php

namespace App\Http\Controllers;

use App\Support\SeoEligibility;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    private const SIZE = 10000;

    private const STATIC_ROUTES = ['home', 'catalog.index', 'replacements.index', 'surplus.index', 'model', 'contact.create', 'rfq.create'];

    public function index(): Response
    {
        $pages = $this->pages();
        $xml = new \XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('sitemapindex');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $this->entry($xml, 'sitemap', route('sitemap.static'));
        foreach ($pages as $page) {
            $this->entry($xml, 'sitemap', route('sitemap.products', ['page' => $page]));
        }
        $xml->endElement();

        return $this->response($xml);
    }

    public function static(): Response
    {
        $xml = $this->urlset();
        foreach (self::STATIC_ROUTES as $name) {
            $this->entry($xml, 'url', route($name));
        }
        foreach (['manufacturers', 'categories'] as $type) {
            $this->entry($xml, 'url', route('seo.directory.index', ['type' => $type]));
        }
        $xml->endElement();

        return $this->response($xml);
    }

    public function products(string $page): Response
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,8}$/D', $page) && in_array((int) $page, $this->pages(), true), 404);
        $page = (int) $page;
        $xml = $this->urlset();
        foreach (SeoEligibility::query()->whereBetween('id', [($page - 1) * self::SIZE + 1, $page * self::SIZE])->select('id')->lazyById(1000) as $part) {
            $this->entry($xml, 'url', route('catalog.show', ['part' => $part->id]));
        }
        $xml->endElement();

        return $this->response($xml);
    }

    /** @return array<int, int> */
    private function pages(): array
    {
        return Cache::remember('seo:sitemap:nonempty-pages:v1', 900, function () {
            return SeoEligibility::query()->selectRaw('FLOOR((id - 1) / 10000) + 1 as bucket')
                ->distinct()->orderBy('bucket')->pluck('bucket')->map(fn ($bucket) => (int) $bucket)->all();
        });
    }

    private function urlset(): \XMLWriter
    {
        $xml = new \XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        return $xml;
    }

    private function entry(\XMLWriter $xml, string $tag, string $url): void
    {
        $xml->startElement($tag);
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $xml->writeElement('loc', rtrim(config('app.url'), '/').$path);
        $xml->endElement();
    }

    private function response(\XMLWriter $xml): Response
    {
        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
