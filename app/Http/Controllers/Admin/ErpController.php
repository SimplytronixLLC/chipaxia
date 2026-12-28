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
        ]);
    }
}
