<?php

final class CustomerQuotationReader
{
    public static function read($db, int $entity, string $uuid, callable $authorize): ?array
    {
        if ($entity < 1 || ! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $uuid)) {
            throw new InvalidArgumentException('Invalid quotation lookup');
        }
        $prefix = MAIN_DB_PREFIX;
        $query = static function (string $sql) use ($db): array {
            $result = $db->query($sql);
            if (! $result) {
                throw new RuntimeException('Quotation database lookup failed');
            }
            $rows = [];
            while ($row = $db->fetch_object($result)) {
                $rows[] = $row;
            }

            return $rows;
        };
        $headers = $query("SELECT p.rowid,p.ref,p.fk_soc,p.fk_statut,p.multicurrency_code,p.fin_validite,p.note_public,p.total_ht,p.total_tva,p.total_ttc,e.chipaxia_rfq_reference FROM {$prefix}propal p JOIN {$prefix}propal_extrafields e ON e.fk_object=p.rowid WHERE p.entity=".$entity." AND e.chipaxia_quote_id='".$db->escape($uuid)."'");
        if (! $headers) {
            return null;
        }
        if (count($headers) !== 1) {
            throw new RuntimeException('Ambiguous quotation identity');
        }
        $h = $headers[0];
        $id = (int) $h->rowid;
        if (! $authorize($id, (int) $h->fk_soc)) {
            throw new RuntimeException('Quotation resource access denied');
        }
        $contacts = $query("SELECT c.fk_socpeople FROM {$prefix}element_contact c JOIN {$prefix}c_type_contact t ON t.rowid=c.fk_c_type_contact WHERE c.element_id=".$id." AND t.element='propal' AND t.source='external' AND t.code='CUSTOMER' AND c.statut=4");
        if (count($contacts) !== 1) {
            throw new RuntimeException('Quotation contact missing or ambiguous');
        }
        $lines = [];
        foreach ($query("SELECT l.rowid,l.qty,l.subprice,l.buy_price_ht,l.tva_tx,l.total_ht,l.total_tva,l.total_ttc,e.part_number,e.manufacturer,e.date_code,e.lead_time,e.part_condition,e.packaging FROM {$prefix}propaldet l LEFT JOIN {$prefix}propaldet_extrafields e ON e.fk_object=l.rowid WHERE l.fk_propal=".$id.' ORDER BY l.rang,l.rowid') as $l) {
            if ((float) $l->qty !== (float) (int) $l->qty) {
                throw new RuntimeException('Unexpected fractional quotation quantity');
            }
            $lines[] = [
                'line_id' => (int) $l->rowid, 'quantity' => (int) $l->qty,
                'unit_price' => (string) $l->subprice, 'unit_cost' => (string) $l->buy_price_ht,
                'tax_rate' => (string) $l->tva_tx, 'net' => (string) $l->total_ht,
                'tax' => (string) $l->total_tva, 'gross' => (string) $l->total_ttc,
                'part_number' => $l->part_number, 'manufacturer' => $l->manufacturer,
                'date_code' => $l->date_code, 'lead_time' => $l->lead_time,
                'part_condition' => $l->part_condition,
                'packaging' => $l->packaging,
            ];
        }

        return [
            'quote_uuid' => $uuid, 'proposal_id' => $id, 'proposal_reference' => $h->ref,
            'proposal_status' => (int) $h->fk_statut, 'customer_id' => (int) $h->fk_soc,
            'contact_id' => (int) $contacts[0]->fk_socpeople,
            'currency' => $h->multicurrency_code, 'rfq_reference' => $h->chipaxia_rfq_reference,
            'valid_until' => substr((string) $h->fin_validite, 0, 10),
            'public_terms' => (string) $h->note_public,
            'net' => (string) $h->total_ht, 'tax' => (string) $h->total_tva,
            'gross' => (string) $h->total_ttc, 'lines' => $lines,
        ];
    }
}
