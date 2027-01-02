<?php

use App\Models\HarvestLog;
use App\Models\Part;
use App\Models\StockOffer;
use App\Models\User;
use App\Services\AdminNotificationService;
use App\Services\CatalogImportService;
use App\Services\PartHarvester;
use App\Services\SupportNotificationProcessor;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('chipaxia:make-admin {email}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("No user with email {$email}.");

        return 1;
    }

    $user->forceFill(['is_admin' => true])->save();
    $this->info("{$email} is now an admin.");

    return 0;
})->purpose('Grant admin access to a registered user');

Artisan::command('chipaxia:import-parts {file} {--limit= : Only the first N rows of a .sql dump}', function (CatalogImportService $importer, string $file) {
    if (! is_file($file)) {
        $this->error("File not found: {$file}");

        return 1;
    }

    $summary = str_ends_with(strtolower($file), '.sql')
        ? $importer->importSqlDump(
            $file,
            (int) $this->option('limit') ?: null,
            progress: fn (int $done) => $done % 10000 === 0 ? $this->line("{$done} rows...") : null,
        )
        : $importer->importCsv('parts', $file);

    foreach (array_slice($summary['errors'], 0, 10) as $error) {
        $this->warn($error);
    }
    $this->info("{$summary['imported']} rows imported, {$summary['skipped']} skipped.");

    return 0;
})->purpose('Import parts from a CSV file or a cached_products SQL dump');

Artisan::command('chipaxia:demo {--remove : Delete the demo data} {--force : Allow in production}', function () {
    if (app()->isProduction() && ! $this->option('force')) {
        $this->error('This is a production site and demo stock would be public. Add --force if you mean it.');

        return 1;
    }

    $domain = '@demo.chipaxia.test';
    $maker = 'Demo Manufacturer';

    if ($this->option('remove')) {
        // Lots go with their parts, and submissions go with their users.
        Part::where('manufacturer', $maker)->delete();
        User::where('email', 'like', '%'.$domain)->delete();
        $this->info('Demo data removed.');

        return 0;
    }

    $password = Str::password(12, symbols: false);
    $users = [];

    foreach ([
        ['buyer', 'buyer', 'approved'],
        ['oem', 'oem', 'pending'],
        ['stockist', 'stockist', 'approved'],
        ['newstockist', 'stockist', 'pending'],
        ['distributor', 'distributor', 'approved'],
        ['rejected', 'distributor', 'rejected'],
    ] as [$handle, $type, $status]) {
        $user = User::firstOrNew(['email' => $handle.$domain]);
        $user->forceFill([
            'name' => 'Demo '.ucfirst($handle),
            'company' => 'Demo '.ucfirst($handle).' Co',
            'phone' => '+1 555 0100',
            'account_type' => $type,
            'account_status' => $status,
            'supplier_code' => 'DEMO-'.strtoupper($handle),
            'email_verified_at' => now(),
            'password' => $password,
        ])->save();
        $users[$handle] = $user;
    }

    // Live lots, so the public surplus and catalog pages have something to show.
    foreach ([
        [1, 'stockist', 2500, 0.42, '2318'],
        [2, 'stockist', 800, 3.10, '2241'],
        [3, 'distributor', 12000, 0.08, '2405'],
        [4, 'distributor', 150, 14.75, '1952'],
    ] as [$n, $handle, $quantity, $price, $dateCode]) {
        $part = Part::firstOrCreate(
            ['part_number' => "DEMO-PART-{$n}", 'manufacturer' => $maker],
            ['category' => 'Demo', 'description' => 'Demo part for testing. Not for sale.', 'lifecycle_status' => 'obsolete'],
        );

        if (! isset($users[$handle])) {
            throw new \RuntimeException('Missing demo supplier.');
        }

        StockOffer::updateOrCreate(['lot_code' => "DEMO-LOT-{$n}"], [
            'part_id' => $part->id,
            'supplier_code' => $users[$handle]->supplier_code,
            'source_type' => 'unclassified',
            'quantity' => $quantity,
            'unit_price' => $price,
            'date_code' => $dateCode,
            'is_active' => true,
        ]);
    }

    // Waiting lines, so there is something to accept or reject.
    foreach ([5 => 'stockist', 6 => 'distributor'] as $n => $handle) {
        if (! isset($users[$handle])) {
            throw new \RuntimeException('Missing demo supplier.');
        }
        $users[$handle]->stockSubmissions()->firstOrCreate(
            ['part_number' => "DEMO-PART-{$n}"],
            ['manufacturer' => $maker, 'quantity' => $n * 100, 'unit_price' => 1.25, 'date_code' => '2330'],
        );
    }

    $this->table(['Email', 'Type', 'Status'], collect($users)->map(
        fn (User $u) => [$u->email, $u->account_type, $u->account_status],
    )->values()->all());
    $this->info("Password for all of them: {$password}");

    return 0;
})->purpose('Create or remove demo users and stock for testing');

Artisan::command('chipaxia:harvest {--calls= : Most API calls to make in this run}', function (PartHarvester $harvester) {
    try {
        $summary = $harvester->run((int) ($this->option('calls') ?: config('harvest.daily_calls')));
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    $this->info("{$summary['calls']} calls made, {$summary['queued']} new parts queued for review.");

    return 0;
})->purpose('Queue parts from Mouser that the catalog does not list yet');

Schedule::command('chipaxia:harvest')
    ->dailyAt(config('harvest.run_at'))
    ->when(fn () => filled(config('harvest.mouser_key')))
    ->withoutOverlapping();

// Opt-in bounded batches. All automatic matches require engineering review.
Schedule::command('chipaxia:discover-ic-alternates --pending --limit=50')
    ->hourlyAt(10)->when(fn () => config('harvest.discovery_schedule.local'))
    ->withoutOverlapping(120);

$discoverySource = config('harvest.discovery_schedule.source');
if (in_array($discoverySource, ['both', 'mouser', 'digikey'], true)) {
    $providerReady = fn () => ($discoverySource === 'digikey' || (config('harvest.mouser_show_on_site') && filled(config('harvest.mouser_key'))
            && HarvestLog::callsToday() + 10 < config('harvest.daily_calls')))
        && ($discoverySource === 'mouser' || (config('harvest.digikey.show_on_site') && filled(config('harvest.digikey.client_id'))
            && filled(config('harvest.digikey.client_secret'))
            && (int) Cache::get('digikey:calls:'.now()->toDateString(), 0) + 10 < config('harvest.digikey.daily_calls')));
    Schedule::command('chipaxia:discover-ic-alternates --pending --limit=2 --external-import --source='.$discoverySource)
        ->hourlyAt(30)->when(fn () => config('harvest.discovery_schedule.external') && $providerReady())
        ->withoutOverlapping(120);
    Schedule::command('chipaxia:discover-ic-alternates --pending --limit=2 --external-import --ordering --source='.$discoverySource)
        ->hourlyAt(50)->when(fn () => config('harvest.discovery_schedule.ordering') && $providerReady())
        ->withoutOverlapping(120);
}

Artisan::command('chipaxia:notifications {--send : Enable opted-in email delivery}', function (AdminNotificationService $service) {
    $counts = $service->counts();
    User::where('is_admin', true)->whereNotNull('email_verified_at')->chunkById(50, function ($users) use ($service, $counts) {
        foreach ($users as $user) {
            $service->capture($user->id, $counts);
            if (! $this->option('send')) {
                continue;
            }
            $prefs = $service->preferences($user->id);
            $critical = array_intersect_key($counts, array_flip(['uncertain', 'failed', 'delayed', 'overdue_rfqs']));
            if ($prefs['email'] && array_sum($critical) > 0) {
                $service->deliver($user, $critical, 'escalation');
            }
            if ($prefs['digest'] && now()->hour >= 9 && array_sum($counts) > 0) {
                $service->deliver($user, $counts, 'digest');
            }
        }
    });
    $this->info('Notification scan complete.');
})->purpose('Capture admin task changes and optionally deliver reminders');
Schedule::command('chipaxia:notifications --send')->everyMinute()->withoutOverlapping(10);

Artisan::command('chipaxia:support-notifications {--limit=25}', function (SupportNotificationProcessor $processor) {
    $this->line(json_encode($processor->run((int) $this->option('limit')), JSON_THROW_ON_ERROR));
})->purpose('Process durable support notification snapshots');
Schedule::command('chipaxia:support-notifications')->everyMinute()->withoutOverlapping(60);

// MEDHORYN jobs require explicit scheduler activation after hosting review.
Schedule::command('medhoryn:process-imports')->everyFifteenMinutes()
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled'))->withoutOverlapping(15);
Schedule::command('medhoryn:validate-domains')->hourlyAt(20)
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled'))->withoutOverlapping(15);
Schedule::command('medhoryn:refresh-contacts')->hourlyAt(40)
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled'))->withoutOverlapping(15);

Schedule::command('medhoryn:process-attachments')->cron('5,20,35,50 * * * *')
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled') && config('medhoryn.historical_sync'))
    ->withoutOverlapping(15);

Schedule::command('medhoryn:run-mailbox-plan')->cron('10,25,40,55 * * * *')
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled') && config('medhoryn.historical_sync'))
    ->withoutOverlapping(15);

Schedule::command('medhoryn:recover-deferred')->hourlyAt(12)
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled') && config('medhoryn.historical_sync') && config('medhoryn.deferred_recovery_enabled'))
    ->withoutOverlapping(15);

Schedule::command('medhoryn:process-pdf')->hourlyAt(17)
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled') && config('medhoryn.historical_sync') && config('medhoryn.pdf_extraction_enabled'))
    ->withoutOverlapping(15);

Schedule::command('medhoryn:evaluate-reply-model --persist')->weeklyOn(0, '03:07')
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled') && config('medhoryn.reply_excerpt_enabled') && config('medhoryn.shadow_training_enabled'))
    ->withoutOverlapping(60);

// Review-only core cycle, separately opt-in.
Schedule::command('medhoryn:core-cycle')->everyFifteenMinutes()
    ->when(fn () => config('medhoryn.enabled') && config('medhoryn.schedule_enabled') && config('medhoryn_live.core_schedule') && !config('medhoryn.outreach'))
    ->withoutOverlapping(15);
