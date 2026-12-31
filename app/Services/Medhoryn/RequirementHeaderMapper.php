<?php

namespace App\Services\Medhoryn;

final class RequirementHeaderMapper
{
    /**
     * @param  array<int, mixed>  $headers
     * @return array<string, int>
     */
    public function map(array $headers): array
    {
        $aliases = [
            'part_number' => ['partnumber', 'mpn', 'partno', 'component', 'manufacturerpartnumber'],
            'manufacturer' => ['manufacturer', 'mfr', 'brand', 'make'],
            'quantity' => ['quantity', 'qty', 'requiredqty', 'requiredquantity'],
            'requirement_date' => ['requirementdate', 'rfqdate', 'enquirydate', 'inquirydate', 'date'],
            'target_price_usd' => ['targetpriceusd', 'usdtargetprice', 'targetusd'],
            'quoted_price_usd' => ['quotedpriceusd', 'usdquotedprice', 'quoteusd'],
            'currency' => ['currency', 'currencycode'],
            'historical_status' => ['orderstatus', 'rfqstatus', 'status'],
            'remarks' => ['remarks', 'notes', 'comments'],
            'source_reference' => ['rfqreference', 'rfqnumber', 'referencenumber', 'rfqid'],
        ];
        $mapping = [];
        foreach ($headers as $index => $header) {
            $key = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $header)));
            foreach ($aliases as $field => $names) {
                if (in_array($key, $names, true) && ! array_key_exists($field, $mapping)) {
                    $mapping[$field] = $index;
                }
            }
        }

        return $mapping;
    }
}
