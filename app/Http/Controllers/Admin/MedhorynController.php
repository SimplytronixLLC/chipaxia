<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class MedhorynController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Medhoryn', [
            'stats' => [
                'contacts' => DB::table('medhoryn_contacts')->count(),
                'unverified' => DB::table('medhoryn_contacts')->where('status', 'unverified')->count(),
                'suppressed' => DB::table('medhoryn_contacts')->whereNotNull('suppressed_at')->count(),
                'imports' => DB::table('medhoryn_imports')->count(),
            ],
            'imports' => DB::table('medhoryn_imports')->latest('id')->limit(10)->get(['id', 'status', 'processed', 'accepted', 'rejected', 'created_at']),
            'operations' => app(\App\Services\Medhoryn\OperationalSnapshot::class)->run(),
            'batchSize' => (int) config('medhoryn.batch_size'),
        ]);
    }
}
