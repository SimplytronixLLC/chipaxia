<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;

final class HistoricalContactRecovery
{
    public function recover(string $email, ?string $name = null): ?int
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync')) {
            return null;
        }

        $email = strtolower(trim($email));
        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $domain = substr($email, (int) strrpos($email, '@') + 1);
        if (in_array($domain, ['simplytronix.com', 'chipaxia.com'], true)) {
            return null;
        }

        DB::table('medhoryn_contacts')->insertOrIgnore([
            'email' => $email,
            'domain' => $domain,
            'name' => $name === null ? null : mb_substr($name, 0, 255),
            'status' => 'unverified',
            'outreach_eligible' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $id = DB::table('medhoryn_contacts')->where('email', $email)->value('id');

        return $id === null ? null : (int) $id;
    }
}
