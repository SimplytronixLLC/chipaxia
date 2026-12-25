<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HarvestLog;
use App\Models\HarvestSearch;
use App\Models\PartCandidate;
use App\Services\PartHarvester;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class HarvestController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Harvest/Index', [
            'automation' => \App\Services\HarvestAutomationSettings::current() + [
                'ca_used'=>(int) \Illuminate\Support\Facades\Cache::get('digikey:calls:'.now()->toDateString(),0),
                'ca_limit'=>(int) config('harvest.digikey.daily_calls'),
                'ca_waiting'=>PartCandidate::where('status','pending')->where('ca_retry_at','>',now())->count(),
                'publish_waiting'=>PartCandidate::where('status','pending')->where('publish_retry_at','>',now())->count(),
                'approved_today'=>PartCandidate::where('status','approved')->where('updated_at','>=',now()->startOfDay())->count(),
                'permissions'=>(bool) (config('harvest.mouser_show_on_site') && config('harvest.digikey.show_on_site')),
            ],
            'searches' => HarvestSearch::orderBy('manufacturer')->orderBy('keyword')->get(),
            'logs' => HarvestLog::latest('id')->limit(30)->get(),
            'usage' => ['used' => HarvestLog::callsToday(), 'limit' => (int) config('harvest.daily_calls')],
            'pending' => PartCandidate::where('status', 'pending')->count(),
            'has_key' => filled(config('harvest.mouser_key')),
            'run_at' => config('harvest.run_at').' '.config('app.timezone'),
        ]);
    }

    public function automation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled'=>['required','boolean'],
            'batch_size'=>['required','integer','min:1','max:100'],
            'ca_reserve'=>['required','integer','min:0','max:'.max(0,(int) config('harvest.digikey.daily_calls'))],
        ]);
        \Illuminate\Support\Facades\DB::table('harvest_automation_settings')->updateOrInsert(['id'=>1], $data + ['updated_at'=>now()]);
        return back();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'keyword' => ['nullable', 'required_without:category', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        // Mouser searches by words only, so a category alone is searched as words.
        $data['keyword'] = ($data['keyword'] ?? null) ?: $data['category'];

        HarvestSearch::create($data);

        return back();
    }

    /** One API call. The page repeats this to show results as they arrive. */
    public function run(Request $request, PartHarvester $harvester): RedirectResponse
    {
        $data = $request->validate(['search_id' => ['nullable', 'integer', 'exists:harvest_searches,id']]);

        $search = isset($data['search_id']) ? HarvestSearch::find($data['search_id']) : null;

        try {
            $log = $harvester->step('manual', $search);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['harvest' => 'Another run is busy. Try again shortly.']);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['harvest' => $e->getMessage()]);
        }

        if (! $log || $log->error) {
            throw ValidationException::withMessages([
                'harvest' => $log->error ?? 'Nothing to run: no active searches, or today\'s call limit is used up.',
            ]);
        }

        return back();
    }

    public function update(Request $request, HarvestSearch $search): RedirectResponse
    {
        $search->update($request->validate(['is_active' => ['required', 'boolean']]));

        return back();
    }

    public function destroy(HarvestSearch $search): RedirectResponse
    {
        $search->delete();

        return back();
    }
}
