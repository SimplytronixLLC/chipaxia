<?php

/**
 * Dolibarr-side writer. Deploy outside the Laravel autoloader.
 * Caller must authenticate, authorize the customer and contact, validate
 * the complete payload and provide an entity-scoped readback verifier.
 */
final class CustomerQuotationWriter
{
    public static function create($db, $user, array $data, callable $verify): array
    {
        global $conf;
        require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
        if (get_class($db) !== 'DoliDBMysqli' || $db->transaction_opened !== 0
            || $conf->currency !== 'USD' || $data['currency'] !== 'USD'
            || ! $user || ! empty($user->socid)
            || ! $user->hasRight('propal', 'creer')
            || ! $user->hasRight('chipaxia', 'customerquotation', 'write')) {
            throw new RuntimeException('Quotation write prerequisites not satisfied');
        }
        if (! $db->begin()) {
            throw new RuntimeException('Cannot begin quotation transaction');
        }
        try {
            $p = new Propal($db);
            $p->socid = $data['customer_id'];
            $p->date = $data['date_timestamp'];
            $p->duree_validite = $data['validity_days'];
            $p->multicurrency_code = 'USD';
            $p->multicurrency_tx = 1;
            $p->note_public = dol_escape_htmltag($data['public_terms'], 0, 1);
            $p->array_options = [
                'options_chipaxia_quote_id' => $data['quote_uuid'],
                'options_chipaxia_rfq_reference' => $data['rfq_reference'],
            ];
            $id = $p->create($user, 1);
            if ($id <= 0) {
                throw new RuntimeException('Quotation header creation failed');
            }
            foreach ($data['lines'] as $index => $line) {
                $options = [];
                foreach (['part_number', 'manufacturer', 'date_code', 'lead_time', 'part_condition'] as $field) {
                    $options['options_'.$field] = $line[$field];
                }
                if (isset($line['packaging'])) {
                    $options['options_packaging'] = $line['packaging'];
                }
                $lineId = $p->addline(
                    dol_escape_htmltag($line['part_number'].' - '.$line['manufacturer']),
                    $line['unit_price'], $line['quantity'], $line['tax_rate'],
                    0, 0, 0, 0, 'HT', 0, 0, 0, $index + 1, 0, 0, 0,
                    $line['unit_cost'], '', '', '', $options
                );
                if ($lineId <= 0) {
                    throw new RuntimeException('Quotation line creation failed');
                }
            }
            if ($p->add_contact($data['contact_id'], 'CUSTOMER', 'external', 1) <= 0) {
                throw new RuntimeException('Quotation contact association failed');
            }
            // The verifier must compare all persisted fields, contacts and
            // monetary totals against the immutable input, or throw.
            $saved = $verify($data, (int) $id);
            if (! is_array($saved) || ($saved['proposal_id'] ?? null) !== (int) $id
                || ($saved['quote_uuid'] ?? null) !== $data['quote_uuid']
                || ($saved['proposal_status'] ?? null) !== 0
                || $db->transaction_opened !== 1) {
                throw new RuntimeException('Quotation readback verification failed');
            }
            if (! $db->commit()) {
                throw new RuntimeException('Quotation commit failed');
            }

            return $saved;
        } catch (Throwable $e) {
            while ($db->transaction_opened > 0) {
                $depth = $db->transaction_opened;
                if (! $db->rollback() || $db->transaction_opened >= $depth) {
                    dol_syslog('Chipaxia quotation rollback failed', LOG_ERR);
                    break;
                }
            }
            throw $e;
        }
    }
}
