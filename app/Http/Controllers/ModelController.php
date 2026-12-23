<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use Inertia\Inertia;
use Inertia\Response;

class ModelController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Model/Index', [
            'stats' => [
                'tracked_parts' => Part::count(),
                'verified_lots' => StockOffer::active()->verified()->count(),
                'verified_replacements' => Replacement::where('confidence', 'verified')->count(),
                'anonymous_suppliers' => StockOffer::active()->distinct()->count('supplier_code'),
                'requests_matched' => SourcingRequest::whereIn('status', ['quoted', 'fulfilled'])->count(),
            ],
        ]);
    }
}
