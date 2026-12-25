<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
class HarvestAutomationSettings {
    public static function current(): array {
        $row = DB::table('harvest_automation_settings')->where('id',1)->first();
        return [
            'master_enabled'=>(bool) config('harvest.automation.enabled'),
            'enabled'=>(bool) ($row->enabled ?? false),
            'batch_size'=>(int) ($row->batch_size ?? config('harvest.automation.batch_size',20)),
            'ca_reserve'=>(int) ($row->ca_reserve ?? config('harvest.automation.ca_reserve',100)),
        ];
    }
    public static function enabled(): bool {
        if (!config('harvest.automation.enabled')) return false;
        return self::current()['enabled'];
    }
}
