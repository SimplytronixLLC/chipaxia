<?php

namespace App\Services\Medhoryn;

final class DomainValidator
{
    public function check(string $domain): string
    {
        if (! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || ! str_contains($domain, '.')) {
            return 'invalid_domain';
        }
        $mx = @dns_get_record($domain.'.', DNS_MX);
        if ($mx === false) {
            return 'dns_unknown';
        }
        if ($mx) {
            foreach ($mx as $record) {
                if (isset($record['target']) && trim($record['target'], '.') !== '') {
                    return 'mx_present';
                }
            }

            return 'null_mx';
        }
        $addresses = @dns_get_record($domain.'.', DNS_A | DNS_AAAA);
        if ($addresses === false) {
            return 'dns_unknown';
        }

        return $addresses ? 'implicit_mx' : 'dns_unknown';
    }
}
