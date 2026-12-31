<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncRfqToErp;
use App\Models\ErpRfqLink;
use App\Models\SourcingRequest;
use App\Services\Erp\CustomerMatch;
use App\Services\Erp\CustomerSync;
use App\Services\Erp\DolibarrClient;
use App\Services\Erp\ErpHealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ErpController extends Controller
{
    public function index(ErpHealthCheck $health): Response
    {
        return Inertia::render('Admin/Erp/Index', [
            'health' => fn () => $health->check(),
            'erp_url' => $this->erpUrl(),
            'writes_enabled' => (bool) config('erp.writes_enabled'),
            'sync_counts' => fn () => DB::table('erp_rfq_sync_runs')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'mapping_count' => fn () => DB::table('erp_rfq_links')->where('status', 'synced')->count(),
            'sync_runs' => fn () => DB::table('erp_rfq_sync_runs as runs')
                ->join('sourcing_requests as rfq', 'rfq.id', '=', 'runs.sourcing_request_id')
                ->leftJoin('erp_rfq_links as links', 'links.sourcing_request_id', '=', 'rfq.id')
                ->orderByDesc('runs.id')->limit(100)
                ->get(['runs.id', 'runs.sourcing_request_id', 'runs.status', 'runs.reason_code', 'runs.candidate_company_id', 'runs.created_at', 'runs.finished_at', 'rfq.reference', 'rfq.company', 'rfq.contact_name', 'rfq.contact_email', 'rfq.country_code', 'runs.approved_by', 'runs.approved_at', 'runs.retry_of_id', 'runs.requested_by', 'links.id as mapping_id', 'links.erp_thirdparty_id', 'links.erp_contact_id']),
            'reconciliation' => fn () => [
                'uncertain_links' => DB::table('erp_rfq_links as links')
                    ->join('sourcing_requests as rfq', 'rfq.id', '=', 'links.sourcing_request_id')
                    ->whereIn('links.status', ['creating_company', 'creating_contact', 'write_uncertain'])
                    ->orderByDesc('links.id')->limit(100)
                    ->get(['links.id', 'links.sourcing_request_id', 'rfq.reference', 'rfq.company', 'links.status', 'links.erp_thirdparty_id', 'links.erp_contact_id', 'links.last_error_code', 'links.updated_at']),
                'attention_runs' => DB::table('erp_rfq_sync_runs as runs')
                    ->join('sourcing_requests as rfq', 'rfq.id', '=', 'runs.sourcing_request_id')
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('erp_rfq_sync_runs as newer')->whereColumn('newer.sourcing_request_id', 'runs.sourcing_request_id')->whereColumn('newer.id', '>', 'runs.id'))
                    ->where(function ($query) {
                        $query->where('runs.status', 'failed')
                            ->orWhere(fn ($q) => $q->whereIn('runs.status', ['queued', 'processing'])->where('runs.updated_at', '<', now()->subMinutes(15)));
                    })
                    ->orderByDesc('runs.id')->limit(100)
                    ->get(['runs.id', 'rfq.reference', 'rfq.company', 'runs.status', 'runs.reason_code', 'runs.updated_at']),
                'missing_history' => DB::table('sourcing_requests as rfq')
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_sync_runs as runs')->whereColumn('runs.sourcing_request_id', 'rfq.id'))
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_links as links')->whereColumn('links.sourcing_request_id', 'rfq.id'))
                    ->orderByDesc('rfq.id')->limit(100)
                    ->get(['rfq.id', 'rfq.reference', 'rfq.company', 'rfq.created_at', 'rfq.contact_name', 'rfq.contact_email', 'rfq.country_code', 'rfq.status', 'rfq.part_number', 'rfq.quantity']),
            ],
            'recovery_audit' => fn () => DB::table('erp_mapping_recoveries as a')->join('sourcing_requests as r', 'r.id', '=', 'a.sourcing_request_id')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->latest('a.id')->limit(100)->get(['a.*', 'r.reference', 'u.name as actor_name']),
            'stalled_audit' => fn () => DB::table('erp_run_resolutions as a')->join('erp_rfq_sync_runs as runs', 'runs.id', '=', 'a.run_id')->join('sourcing_requests as r', 'r.id', '=', 'runs.sourcing_request_id')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->latest('a.id')->limit(100)->get(['a.id', 'a.actor_id', 'a.reason', 'a.created_at', 'a.before_run as before_mapping', 'r.reference', 'u.name as actor_name', DB::raw("'failed: operator_stalled_resolution' as after_mapping")]),
            'identity_audit' => fn () => DB::table('erp_identity_corrections as a')->join('sourcing_requests as r', 'r.id', '=', 'a.sourcing_request_id')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->latest('a.id')->limit(100)->get(['a.*', 'r.reference', 'u.name as actor_name']),
            'activity' => fn () => DB::table('erp_api_logs')->latest('id')->limit(100)->get(['id', 'operation', 'outcome', 'http_status', 'duration_ms', 'actor_id', 'created_at']),
        ]);
    }

    public function notifications(): JsonResponse
    {
        $latest = DB::table('erp_rfq_sync_runs as runs')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_sync_runs as newer')->whereColumn('newer.sourcing_request_id', 'runs.sourcing_request_id')->whereColumn('newer.id', '>', 'runs.id'));
        $unmapped = (clone $latest)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_links as links')->whereColumn('links.sourcing_request_id', 'runs.sourcing_request_id'));

        return response()->json([
            'approvals' => (clone $unmapped)->where('runs.status', 'review')->where('runs.reason_code', 'new_contact_requires_company_approval')->count(),
            'reviews' => (clone $latest)->where('runs.status', 'review')->where(fn ($q) => $q->whereNull('runs.reason_code')->orWhere('runs.reason_code', '!=', 'new_contact_requires_company_approval'))->count(),
            'failed' => (clone $latest)->where('runs.status', 'failed')->count(),
            'delayed' => (clone $latest)->whereIn('runs.status', ['queued', 'processing'])->where('runs.updated_at', '<', now()->subMinutes(15))->count(),
            'uncertain' => DB::table('erp_rfq_links')->whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->count(),
            'skipped' => (clone $unmapped)->where('runs.status', 'skipped')->count(),
            'legacy' => DB::table('sourcing_requests as rfq')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_sync_runs as runs')->whereColumn('runs.sourcing_request_id', 'rfq.id'))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_links as links')->whereColumn('links.sourcing_request_id', 'rfq.id'))->count(),
        ])->header('Cache-Control', 'no-store');
    }

    public function resolveStalled(Request $request, int $run): RedirectResponse
    {
        $data = $request->validate(['confirmed' => ['accepted'], 'reason' => ['required', 'string', 'min:10', 'max:1000']]);
        if (config('erp.writes_enabled')) {
            return back()->withErrors(['stalled' => 'Disable ERP writes first.']);
        }
        try {
            $ok = Cache::lock('erp:customer-creation', 7200)->block(3, fn () => DB::transaction(function () use ($run, $request, $data) {
                // Conservative: no ERP queue entries at all; operator must stop all workers.
                if (DB::table('jobs')->where('queue', 'erp')->exists()) {
                    return false;
                }
                $old = DB::table('erp_rfq_sync_runs')->where('id', $run)->whereIn('status', ['queued', 'processing'])->where('updated_at', '<', now()->subHours(2))->first();
                if (! $old || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $old->sourcing_request_id)->where('id', '>', $run)->exists()) {
                    return false;
                }
                DB::table('erp_run_resolutions')->insert(['run_id' => $run, 'actor_id' => $request->user()->id, 'before_run' => json_encode($old, JSON_THROW_ON_ERROR), 'reason' => $data['reason'], 'created_at' => now()]);
                DB::table('erp_rfq_sync_runs')->where('id', $run)->update(['status' => 'failed', 'reason_code' => 'operator_stalled_resolution', 'finished_at' => now(), 'updated_at' => now()]);

                return true;
            }));
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }

        return $ok ? back() : back()->withErrors(['stalled' => 'Resolution blocked. Stop all workers, inspect queue and wait at least two hours. No automatic retry.']);
    }

    public function recoverMissingContact(Request $request, int $mapping, CustomerMatch $match, DolibarrClient $client): RedirectResponse
    {
        $data = $request->validate(['confirmed' => ['accepted'], 'company_id' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:10', 'max:1000']]);
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
            return back()->withErrors(['recover' => 'ERP writes must be explicitly enabled for contact creation.']);
        }
        try {
            $ok = Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($mapping, $match, $client, $request, $data) {
                $link = DB::table('erp_rfq_links')->where('id', $mapping)->first();
                $company = (int) $data['company_id'];
                if (! $link || ! in_array($link->status, ['creating_contact', 'write_uncertain'], true) || (int) $link->erp_thirdparty_id !== $company || $link->erp_contact_id !== null
                    || DB::table('jobs')->where('queue', 'erp')->exists()
                    || DB::table('erp_rfq_links')->where('id', '!=', $mapping)->whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->exists()
                    || DB::table('erp_rfq_sync_runs')->whereIn('status', ['queued', 'processing'])->exists()) {
                    return false;
                }
                $row = SourcingRequest::find((int) $link->sourcing_request_id);
                if (! $row || ! in_array($row->status, ['open', 'sourcing', 'quoted'], true) || ! filter_var($row->contact_email, FILTER_VALIDATE_EMAIL) || ! trim($row->contact_name)) {
                    return false;
                }
                $screen = $match->preflight($row);
                $c = $screen['company']['candidates'] ?? [];
                if (count($c) !== 1 || ($screen['company']['reason'] ?? '') !== 'Verify company identity before linking' || ! ($c[0]['name_match'] ?? false) || ! ($c[0]['country_match'] ?? false) || (int) $c[0]['erp_id'] !== $company || ! ($screen['contact_scan_complete'] ?? false) || ! empty($screen['contact_candidates'])) {
                    return false;
                }
                foreach ($screen['local_links'] as $candidate) {
                    if ((int) $candidate['sourcing_request_id'] === (int) $row->id) {
                        continue;
                    }
                    $previous = SourcingRequest::find((int) $candidate['sourcing_request_id']);
                    if (! $previous || $candidate['status'] !== 'synced' || (int) $candidate['erp_thirdparty_id'] !== $company || strtoupper((string) $previous->country_code) !== strtoupper((string) $row->country_code) || mb_strtolower(trim($previous->contact_email)) === mb_strtolower(trim($row->contact_email))) {
                        return false;
                    }
                }
                $run = DB::transaction(function () use ($link, $row, $request, $data, $company) {
                    if (DB::table('erp_rfq_links')->where('id', $link->id)->first() != $link || DB::table('erp_rfq_sync_runs')->whereIn('status', ['queued', 'processing'])->exists() || $row->fresh()?->only(['company', 'country_code', 'contact_email', 'contact_name', 'contact_phone', 'status']) !== $row->only(['company', 'country_code', 'contact_email', 'contact_name', 'contact_phone', 'status'])) {
                        return null;
                    }
                    DB::table('erp_rfq_links')->where('id', $link->id)->update(['status' => 'creating_contact', 'attempts' => $link->attempts + 1, 'updated_at' => now()]);
                    DB::table('erp_mapping_recoveries')->insert(['sourcing_request_id' => $row->id, 'mapping_id' => $link->id, 'actor_id' => $request->user()->id, 'before_mapping' => json_encode($link, JSON_THROW_ON_ERROR), 'after_mapping' => json_encode(DB::table('erp_rfq_links')->where('id', $link->id)->first(), JSON_THROW_ON_ERROR), 'reason' => 'Contact creation authorized: '.$data['reason'], 'created_at' => now()]);

                    return DB::table('erp_rfq_sync_runs')->insertGetId(['sourcing_request_id' => $row->id, 'status' => 'processing', 'reason_code' => 'missing_contact_recovery', 'candidate_company_id' => $company, 'requested_by' => $request->user()->id, 'approved_by' => $request->user()->id, 'approved_at' => now(), 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                });
                if (! $run) {
                    return false;
                }
                try {
                    $contact = $client->createContact($company, $row->contact_name, $row->contact_email, $row->contact_phone);
                    DB::transaction(function () use ($link, $row, $request, $data, $run, $contact) {
                        $before = DB::table('erp_rfq_links')->where('id', $link->id)->first();
                        DB::table('erp_rfq_links')->where('id', $link->id)->update(['erp_contact_id' => $contact, 'status' => 'synced', 'last_error_code' => null, 'synced_at' => now(), 'updated_at' => now()]);
                        DB::table('erp_mapping_recoveries')->insert(['sourcing_request_id' => $row->id, 'mapping_id' => $link->id, 'actor_id' => $request->user()->id, 'before_mapping' => json_encode($before, JSON_THROW_ON_ERROR), 'after_mapping' => json_encode(DB::table('erp_rfq_links')->where('id', $link->id)->first(), JSON_THROW_ON_ERROR), 'reason' => $data['reason'], 'created_at' => now()]);
                        DB::table('erp_rfq_sync_runs')->where('id', $run)->update(['status' => 'synced', 'finished_at' => now(), 'updated_at' => now()]);
                    });
                } catch (\Throwable $e) {
                    DB::transaction(function () use ($link, $run) {
                        DB::table('erp_rfq_links')->where('id', $link->id)->update(['status' => 'write_uncertain', 'last_error_code' => 'manual_reconciliation_required', 'updated_at' => now()]);
                        DB::table('erp_rfq_sync_runs')->where('id', $run)->update(['status' => 'failed', 'reason_code' => 'contact_recovery_uncertain', 'finished_at' => now(), 'updated_at' => now()]);
                    });
                    throw $e;
                }

                return true;
            });
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }

        return $ok ? back() : back()->withErrors(['recover' => 'Contact recovery blocked or uncertain. Inspect ERP again; do not blindly retry.']);
    }

    public function recoverMapping(Request $request, int $mapping, CustomerMatch $match): RedirectResponse
    {
        $data = $request->validate([
            'confirmed' => ['accepted'],
            'company_id' => ['required', 'integer', 'min:1'],
            'contact_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        if (! config('erp.enabled') || config('erp.writes_enabled')) {
            return back()->withErrors(['recover' => 'Recovery requires ERP enabled and remote writes disabled.']);
        }
        try {
            $ok = Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($request, $mapping, $match, $data) {
                $link = DB::table('erp_rfq_links')->where('id', $mapping)->first();
                if (! $link || ! in_array($link->status, ['creating_company', 'creating_contact', 'write_uncertain'], true)) {
                    return false;
                }
                $row = SourcingRequest::find((int) $link->sourcing_request_id);
                if (! $row || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $row->id)->whereIn('status', ['queued', 'processing'])->exists()) {
                    return false;
                }
                $companyId = (int) $data['company_id'];
                $contactId = (int) $data['contact_id'];
                if (($link->erp_thirdparty_id !== null && (int) $link->erp_thirdparty_id !== $companyId)
                    || ($link->erp_contact_id !== null && (int) $link->erp_contact_id !== $contactId)) {
                    return false;
                }
                $screen = $match->preflight($row);
                $companies = $screen['company']['candidates'] ?? [];
                $contacts = $screen['contact_candidates'] ?? [];
                if (count($companies) !== 1 || count($contacts) !== 1
                    || ($screen['company']['reason'] ?? '') !== 'Verify company identity before linking'
                    || ! ($screen['contact_scan_complete'] ?? false)
                    || ! ($companies[0]['name_match'] ?? false) || ! ($companies[0]['country_match'] ?? false)
                    || (int) $companies[0]['erp_id'] !== $companyId
                    || (int) $contacts[0]['erp_contact_id'] !== $contactId
                    || (int) $contacts[0]['erp_thirdparty_id'] !== $companyId) {
                    return false;
                }
                foreach ($screen['local_links'] as $candidate) {
                    if ((int) $candidate['sourcing_request_id'] === (int) $row->id) {
                        continue;
                    }
                    $previous = SourcingRequest::find((int) $candidate['sourcing_request_id']);
                    if (! $previous || $candidate['status'] !== 'synced'
                        || (int) $candidate['erp_thirdparty_id'] !== $companyId
                        || strtoupper((string) $previous->country_code) !== strtoupper((string) $row->country_code)
                        || (mb_strtolower(trim($previous->contact_email)) === mb_strtolower(trim($row->contact_email))) !== ((int) $candidate['erp_contact_id'] === $contactId)) {
                        return false;
                    }
                }

                return DB::transaction(function () use ($link, $row, $request, $data, $companyId, $contactId) {
                    if (DB::table('erp_rfq_links')->where('id', $link->id)->first() != $link
                        || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $row->id)->whereIn('status', ['queued', 'processing'])->exists()
                        || $row->fresh()?->only(['company', 'country_code', 'contact_email', 'contact_name']) !== $row->only(['company', 'country_code', 'contact_email', 'contact_name'])) {
                        return false;
                    }
                    DB::table('erp_rfq_links')->where('id', $link->id)->update([
                        'erp_thirdparty_id' => $companyId, 'erp_contact_id' => $contactId, 'status' => 'synced',
                        'last_error_code' => null, 'synced_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('erp_mapping_recoveries')->insert([
                        'sourcing_request_id' => $row->id, 'mapping_id' => $link->id, 'actor_id' => $request->user()->id,
                        'before_mapping' => json_encode($link, JSON_THROW_ON_ERROR),
                        'after_mapping' => json_encode(DB::table('erp_rfq_links')->where('id', $link->id)->first(), JSON_THROW_ON_ERROR),
                        'reason' => $data['reason'], 'created_at' => now(),
                    ]);
                    DB::table('erp_rfq_sync_runs')->insert([
                        'sourcing_request_id' => $row->id, 'status' => 'synced', 'reason_code' => 'verified_mapping_recovery',
                        'candidate_company_id' => $companyId, 'requested_by' => $request->user()->id, 'approved_by' => $request->user()->id,
                        'approved_at' => now(), 'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                    ]);

                    return true;
                });
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['recover' => 'Recovery failed. Refresh and inspect before retrying.']);
        }

        return $ok ? back() : back()->withErrors(['recover' => 'Recovery blocked: active run, conflicting mapping or incomplete ERP identity match.']);
    }

    public function linkExisting(Request $request, int $rfq, CustomerMatch $match): RedirectResponse
    {
        $data = $request->validate([
            'confirmed' => ['accepted'],
            'company_id' => ['required', 'integer', 'min:1'],
            'contact_id' => ['required', 'integer', 'min:1'],
        ]);
        if (! config('erp.enabled')) {
            return back()->withErrors(['link' => 'ERP integration disabled.']);
        }
        try {
            $linked = Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($request, $rfq, $match, $data) {
                $row = SourcingRequest::find($rfq);
                if (! $row || ! in_array($row->status, ['open', 'sourcing', 'quoted'], true)
                    || DB::table('erp_rfq_links')->where('sourcing_request_id', $rfq)->exists()
                    || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $rfq)->exists()
                    || DB::table('erp_rfq_links')->whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->exists()) {
                    return false;
                }
                $screen = $match->preflight($row);
                $companies = $screen['company']['candidates'] ?? [];
                $contacts = $screen['contact_candidates'] ?? [];
                if (count($companies) !== 1 || count($contacts) !== 1
                    || ($screen['company']['reason'] ?? '') !== 'Verify company identity before linking'
                    || ! ($screen['contact_scan_complete'] ?? false)
                    || ! ($companies[0]['name_match'] ?? false) || ! ($companies[0]['country_match'] ?? false)
                    || (int) $companies[0]['erp_id'] !== (int) $data['company_id']
                    || (int) $contacts[0]['erp_contact_id'] !== (int) $data['contact_id']
                    || (int) $contacts[0]['erp_thirdparty_id'] !== (int) $data['company_id']) {
                    return false;
                }
                foreach ($screen['local_links'] as $candidate) {
                    $previous = SourcingRequest::find((int) $candidate['sourcing_request_id']);
                    if (! $previous || $candidate['status'] !== 'synced'
                        || (int) $candidate['erp_thirdparty_id'] !== (int) $data['company_id']
                        || strtoupper((string) $previous->country_code) !== strtoupper((string) $row->country_code)
                        || (mb_strtolower(trim($previous->contact_email)) === mb_strtolower(trim($row->contact_email))) !== ((int) $candidate['erp_contact_id'] === (int) $data['contact_id'])) {
                        return false;
                    }
                }

                return DB::transaction(function () use ($row, $request, $data) {
                    if (DB::table('erp_rfq_links')->where('sourcing_request_id', $row->id)->exists()
                        || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $row->id)->exists()
                        || $row->fresh()?->only(['company', 'country_code', 'contact_email', 'contact_name', 'status']) !== $row->only(['company', 'country_code', 'contact_email', 'contact_name', 'status'])) {
                        return false;
                    }
                    ErpRfqLink::create([
                        'sourcing_request_id' => $row->id,
                        'erp_thirdparty_id' => $data['company_id'],
                        'erp_contact_id' => $data['contact_id'],
                        'status' => 'synced', 'attempts' => 1, 'synced_at' => now(),
                    ]);
                    DB::table('erp_rfq_sync_runs')->insert([
                        'sourcing_request_id' => $row->id, 'status' => 'synced',
                        'reason_code' => 'verified_existing_link', 'candidate_company_id' => $data['company_id'],
                        'requested_by' => $request->user()->id, 'approved_by' => $request->user()->id,
                        'approved_at' => now(), 'started_at' => now(), 'finished_at' => now(),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);

                    return true;
                });
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['link' => 'Linking failed. Refresh and inspect mapping status.']);
        }

        return $linked ? back() : back()->withErrors(['link' => 'Linking blocked by current identity, history or mapping checks.']);
    }

    public function correctIdentity(Request $request, int $rfq): RedirectResponse
    {
        $fields = ['company', 'contact_name', 'contact_email', 'country_code'];
        $data = $request->validate([
            'company' => ['required', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_email' => ['required', 'email', 'max:255'],
            'country_code' => ['required', 'string', 'regex:/^[A-Z]{2}$/', Rule::in(\ResourceBundle::getLocales('') ? array_values(array_filter(array_unique(array_map(fn ($locale) => \Locale::getRegion($locale), \ResourceBundle::getLocales(''))), fn ($code) => preg_match('/^[A-Z]{2}$/', $code) === 1)) : [])],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'confirmed' => ['accepted'],
            'original' => ['required', 'array:company,contact_name,contact_email,country_code'],
            'original.company' => ['present', 'nullable', 'string'],
            'original.contact_name' => ['present', 'nullable', 'string'],
            'original.contact_email' => ['present', 'nullable', 'string'],
            'original.country_code' => ['present', 'nullable', 'string'],
        ]);
        try {
            $saved = Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($request, $rfq, $data, $fields) {
                return DB::transaction(function () use ($request, $rfq, $data, $fields) {
                    $row = SourcingRequest::find($rfq);
                    if (! $row || ! in_array($row->status, ['open', 'sourcing', 'quoted'], true)
                        || DB::table('erp_rfq_links')->where('sourcing_request_id', $rfq)->exists()
                        || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $rfq)->exists()) {
                        return false;
                    }
                    $before = $row->only($fields);
                    foreach ($fields as $field) {
                        if ($before[$field] !== $data['original'][$field]) {
                            return false;
                        }
                    }
                    $after = array_intersect_key($data, array_flip($fields));
                    if ($before == $after) {
                        return false;
                    }
                    $row->forceFill($after)->save();
                    DB::table('erp_identity_corrections')->insert([
                        'sourcing_request_id' => $rfq,
                        'actor_id' => $request->user()->id,
                        'before_identity' => json_encode($before, JSON_THROW_ON_ERROR),
                        'after_identity' => json_encode($after, JSON_THROW_ON_ERROR),
                        'reason' => $data['reason'],
                        'created_at' => now(),
                    ]);

                    return true;
                });
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['identity' => 'Correction failed. Refresh and verify current identity.']);
        }

        return $saved ? back() : back()->withErrors(['identity' => 'Correction unavailable, unchanged or stale. Only active RFQs without ERP history or mappings may be edited.']);
    }

    public function compareCustomer(int $rfq, CustomerMatch $match): JsonResponse
    {
        $row = SourcingRequest::findOrFail($rfq);
        abort_unless(config('erp.enabled'), 503);
        try {
            return response()->json([
                'rfq' => $row->only(['id', 'reference', 'company', 'country_code', 'contact_name', 'contact_email']),
                'comparison' => $match->preflight($row),
                'checked_at' => now()->toIso8601String(),
                'corrections' => DB::table('erp_identity_corrections')->where('sourcing_request_id', $rfq)->latest('id')->limit(20)->get()->map(fn ($entry) => ['id' => $entry->id, 'actor_id' => $entry->actor_id, 'reason' => $entry->reason, 'created_at' => $entry->created_at, 'before' => json_decode($entry->before_identity, true), 'after' => json_decode($entry->after_identity, true)]),
            ])->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'ERP comparison unavailable. Do not assume no match.'], 503)->header('Cache-Control', 'no-store');
        }
    }

    public function queueMissing(Request $request, int $rfq): RedirectResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
            return back()->withErrors(['recovery' => 'ERP writes are disabled.']);
        }
        try {
            $queued = Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($request, $rfq) {
                return DB::transaction(function () use ($request, $rfq) {
                    $row = SourcingRequest::find($rfq);
                    if (! $row || ! in_array($row->status, ['open', 'sourcing', 'quoted'], true)
                        || ! preg_match('/^[A-Z]{2}$/', (string) $row->country_code)
                        || ! filter_var($row->contact_email, FILTER_VALIDATE_EMAIL)
                        || ! trim((string) $row->company) || ! trim((string) $row->contact_name)
                        || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $rfq)->exists()
                        || DB::table('erp_rfq_links')->where('sourcing_request_id', $rfq)->exists()
                        || DB::table('erp_rfq_links')->whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->exists()) {
                        return false;
                    }
                    $id = DB::table('erp_rfq_sync_runs')->insertGetId([
                        'sourcing_request_id' => $rfq,
                        'status' => 'queued',
                        'requested_by' => $request->user()->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    Bus::dispatch((new SyncRfqToErp($rfq, $id))->beforeCommit());

                    return true;
                });
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['recovery' => 'Unable to queue RFQ. Check current synchronization history.']);
        }

        return $queued ? back() : back()->withErrors(['recovery' => 'RFQ is not eligible. Check identity, country, status and existing ERP records.']);
    }

    public function retrySkipped(Request $request, int $run): RedirectResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
            return back()->withErrors(['retry' => 'ERP writes are disabled.']);
        }
        try {
            $queued = Cache::lock('erp:customer-creation', 7200)->block(3, function () use ($request, $run) {
                return DB::transaction(function () use ($request, $run) {
                    $row = DB::table('erp_rfq_sync_runs')->where('id', $run)->first();
                    if (! $row || $row->status !== 'skipped' || $row->reason_code !== 'writes_disabled'
                        || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $row->sourcing_request_id)->where('id', '>', $run)->exists()
                        || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $row->sourcing_request_id)->whereIn('status', ['queued', 'processing', 'failed'])->exists()
                        || DB::table('erp_rfq_links')->where('sourcing_request_id', $row->sourcing_request_id)->exists()
                        || DB::table('erp_rfq_links')->whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->exists()) {
                        return false;
                    }
                    $id = DB::table('erp_rfq_sync_runs')->insertGetId([
                        'sourcing_request_id' => $row->sourcing_request_id,
                        'status' => 'queued',
                        'retry_of_id' => $run,
                        'requested_by' => $request->user()->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    Bus::dispatch((new SyncRfqToErp($row->sourcing_request_id, $id))->beforeCommit());

                    return true;
                });
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['retry' => 'Unable to queue synchronization. Refresh and check status.']);
        }

        return $queued ? back() : back()->withErrors(['retry' => 'Retry unavailable. Check current run and mapping status.']);
    }

    public function approveContact(Request $request, int $run, CustomerSync $sync): RedirectResponse
    {
        $request->validate(['confirmed' => ['accepted'], 'company_id' => ['required', 'integer', 'min:1']]);
        if (! config('erp.enabled') || ! config('erp.writes_enabled')) {
            return back()->withErrors(['approval' => 'ERP writes are disabled.']);
        }
        $row = DB::table('erp_rfq_sync_runs')->where('id', $run)->first();
        if (! $row || $row->status !== 'review' || $row->reason_code !== 'new_contact_requires_company_approval'
            || (int) $row->candidate_company_id !== (int) $request->input('company_id')
            || DB::table('erp_rfq_sync_runs')->where('sourcing_request_id', $row->sourcing_request_id)->where('id', '>', $run)->exists()) {
            return back()->withErrors(['approval' => 'Approval is stale or unavailable.']);
        }
        $rfq = SourcingRequest::findOrFail((int) $row->sourcing_request_id);
        $claimed = DB::table('erp_rfq_sync_runs')->where('id', $run)->where('status', 'review')
            ->update(['status' => 'processing', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'updated_at' => now(), 'finished_at' => null]);
        if ($claimed !== 1) {
            return back()->withErrors(['approval' => 'Approval already processed.']);
        }
        try {
            $sync->approveNewContact($rfq, (int) $row->candidate_company_id);
            DB::table('erp_rfq_sync_runs')->where('id', $run)->update(['status' => 'synced', 'reason_code' => null, 'finished_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            DB::table('erp_rfq_sync_runs')->where('id', $run)->update(['status' => 'failed', 'reason_code' => 'approval_failed_check_mapping', 'finished_at' => now(), 'updated_at' => now()]);

            return back()->withErrors(['approval' => 'Approval failed. Check ERP mapping before retrying.']);
        }

        return back();
    }

    private function erpUrl(): ?string
    {
        $url = rtrim((string) config('erp.base_url'), '/');
        $parts = parse_url($url);

        if (! $parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || (($parts['scheme'] ?? '') !== 'https' && ! app()->environment('local', 'testing'))
            || ! str_ends_with($url, '/api/index.php')) {
            return null;
        }

        return substr($url, 0, -strlen('/api/index.php')).'/';
    }
}
