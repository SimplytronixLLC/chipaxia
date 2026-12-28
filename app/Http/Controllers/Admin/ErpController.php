<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Erp\ErpHealthCheck;
use Inertia\Inertia;
use Inertia\Response;

class ErpController extends Controller
{
    public function index(ErpHealthCheck $health): Response
    {
        return Inertia::render('Admin/Erp/Index', [
            'health' => $health->check(),
            'erp_url' => $this->erpUrl(),
        ]);
    }
    private function erpUrl(): ?string
    {
        $url = rtrim((string) config('erp.base_url'), '/');
        $parts = parse_url($url);

        if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || (($parts['scheme'] ?? '') !== 'https' && !app()->environment('local', 'testing'))
            || !str_ends_with($url, '/api/index.php')) {
            return null;
        }

        return substr($url, 0, -strlen('/api/index.php')).'/';
    }
}
