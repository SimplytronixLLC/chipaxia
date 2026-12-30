<?php

namespace App\Http\Controllers;

use App\Support\SeoEligibility;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    private const SIZE = 10000;
    private const STATIC_ROUTES = ['home', 'catalog.index', 'replacements.index', 'surplus.index', 'model', 'contact.create', 'rfq.create'];

    public function index(): Response
    {
        $max = Cache::remember('seo:sitemap:max-id', 3600, fn () => (int) SeoEligibility::query()->max('id'));
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('sitemapindex');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $this->entry($xml, 'sitemap', route('sitemap.static'));
        for ($page = 1; $page <= (int) ceil($max / self::SIZE); $page++) {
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

    public function products(int $page): Response
    {
        abort_if($page < 1 || $page > (int) ceil(SeoEligibility::query()->max('id') / self::SIZE), 404);
        $xml = $this->urlset();
        foreach (SeoEligibility::query()->whereBetween('id', [($page - 1) * self::SIZE + 1, $page * self::SIZE])->select('id')->lazyById(1000) as $part) {
            $this->entry($xml, 'url', route('catalog.show', ['part' => $part->id]));
        }
        $xml->endElement();
        return $this->response($xml);
    }

    private function urlset(): \XMLWriter
    {
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        return $xml;
    }

    private function entry(\XMLWriter $xml, string $tag, string $url): void
    {
        $xml->startElement($tag);
        $xml->writeElement('loc', $url);
        $xml->endElement();
    }

    private function response(\XMLWriter $xml): Response
    {
        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
