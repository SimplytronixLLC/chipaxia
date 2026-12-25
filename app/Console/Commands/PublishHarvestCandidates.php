<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Models\PartCandidate;
use App\Services\HarvestCandidateValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublishHarvestCandidates extends Command
{
    protected $signature = 'chipaxia:publish-harvest {--limit=20} {--apply}';
    protected $description = 'Publish validated harvested components without importing distributor stock';

    public function handle(HarvestCandidateValidator $validator): int
    {
        $limit = max(1, min(100, (int) $this->option('limit')));
        $apply = (bool) $this->option('apply');
        $checked = $eligible = $published = $failed = 0;
        foreach (PartCandidate::where('status', 'pending')->where('source', 'mouser')->where(fn ($q) => $q->whereNull('publish_retry_at')->orWhere('publish_retry_at', '<=', now()))->lazyById(200) as $candidate) {
            if ($checked >= $limit) break;
            $raw = json_decode($candidate->raw_data, true);
            if (empty($raw['DigiKey']['specs'])) continue;
            $checked++;
            $result = $validator->inspect($candidate);
            if (!$result['eligible']) {
                if ($apply) PartCandidate::whereKey($candidate->id)->where('status','pending')->update(['publish_retry_at'=>now()->addDays(7)]);
                $this->line($candidate->part_number.' | Review: '.implode('; ', $result['reasons']));
                continue;
            }
            $eligible++;
            if (!$apply) {
                $this->line($candidate->part_number.' | Eligible');
                continue;
            }
            try {
                $key = 'ic-external-import:'.hash('sha256', strtolower($candidate->part_number).'|'.\App\Services\PartHarvester::makerKey($candidate->manufacturer));
                $part = Cache::lock($key, 120)->block(5, fn () => DB::transaction(function () use ($candidate, $validator) {
                    $fresh = PartCandidate::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    $result = $validator->inspect($fresh);
                    if (!$result['eligible']) return null;
                    $raw = json_decode($fresh->raw_data, true);
                    $url = $raw['DataSheetUrl'] ?? null;
                    $part = new Part([
                        'part_number'=>strtoupper($fresh->part_number),
                        'manufacturer'=>$fresh->manufacturer,
                        'category'=>Str::limit($fresh->category, 250, ''),
                        'description'=>Str::limit($fresh->description, 250, ''),
                        'specifications'=>$result['specs'],
                        'package_type'=>isset($result['specs']['Package / Case']) ? Str::limit($result['specs']['Package / Case'], 120, '') : null,
                        'lifecycle_status'=>'unknown',
                        'rohs_compliant'=>false,
                        'rohs_status'=>'unknown',
                        'datasheet_url'=>is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true) ? $url : null,
                        'sourcing_note'=>'External catalog discovery; request availability confirmation.',
                    ]);
                    $part->data_source = 'mouser';
                    $part->specs_source = 'DigiKey';
                    $part->save();
                    $fresh->forceFill(['status'=>'approved'])->save();
                    return $part;
                }));
                if ($part) {
                    $published++;
                    $this->info($part->part_number.' | Published #'.$part->id);
                    try {
                        $discovery = app(\App\Services\AlternateDiscoveryService::class);
                        if ($discovery->hasDiscoveryEvidence($part)) {
                            Cache::lock('ic-discovery:part:'.$part->id, 180)->get(fn () =>
                                DB::transaction(fn () => $discovery->discoverFor($part, 2)));
                        }
                    } catch (\Throwable $e) {
                        report($e);
                        $this->warn('Local alternate discovery failed; published part retained.');
                    }
                } else {
                    $this->warn($candidate->part_number.' | Changed during validation; retained.');
                }
            } catch (\Throwable $e) {
                report($e);
                $failed++;
                PartCandidate::whereKey($candidate->id)->where('status','pending')->update(['publish_retry_at'=>now()->addHour()]);
                $this->warn($candidate->part_number.' | Publication failed; retained.');
            }
        }
        $this->info("Checked: {$checked}; eligible: {$eligible}; published: {$published}; failed: {$failed}.");
        if (!$apply) $this->info('Preview only. Use --apply to publish.');
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
