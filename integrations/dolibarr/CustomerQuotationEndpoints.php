<?php

use Luracast\Restler\RestException;

require_once __DIR__.'/CustomerQuotationReader.php';
require_once __DIR__.'/CustomerQuotationWriter.php';
require_once __DIR__.'/CustomerQuotationVerifier.php';
require_once __DIR__.'/CustomerQuotationPayload.php';

/** Include this trait in the existing ChipaxiaApi class. */
trait CustomerQuotationEndpoints
{
    private function quotationUser(bool $write = false)
    {
        $user = DolibarrApiAccess::$user;
        if (!isModEnabled('chipaxia') || !isModEnabled('propal')
            || !$user || !empty($user->socid)
            || !$user->hasRight('chipaxia', 'customerquotation', 'read')
            || !$user->hasRight('propal', 'lire')
            || !$user->hasRight('societe', 'lire')
            || ($write && (!$user->hasRight('chipaxia', 'customerquotation', 'write')
                || !$user->hasRight('propal', 'creer')))) {
            throw new RestException(403, 'Access denied');
        }
        return $user;
    }

    private function quotationRead(string $uuid): ?array
    {
        global $conf;
        return CustomerQuotationReader::read($this->db, (int) $conf->entity, $uuid,
            function ($id, $customer) {
                return DolibarrApi::_checkAccessToResource('propal', $id)
                    && DolibarrApi::_checkAccessToResource('societe', $customer);
            });
    }

    /**
     * Retrieve a customer quotation by UUID.
     * @param string $uuid
     * @return array
     * @url GET /customerquotations/{uuid}
     */
    public function getCustomerQuotation($uuid)
    {
        $this->quotationUser();
        try {
            $saved = $this->quotationRead($uuid);
        } catch (InvalidArgumentException $e) {
            throw new RestException(400, 'Invalid quotation UUID');
        } catch (Throwable $e) {
            throw new RestException(409, 'Quotation lookup could not be verified');
        }
        if ($saved === null) {
            throw new RestException(404, 'Customer quotation not found');
        }
        return $saved;
    }

    /**
     * Create an atomic draft customer quotation.
     * @param array $request_data
     * @return array
     * @url POST /customerquotations
     */
    public function createCustomerQuotation($request_data = null)
    {
        global $conf;
        $user = $this->quotationUser(true);
        if (!is_array($request_data)) {
            throw new RestException(400, 'Invalid request body');
        }
        try {
            $d = CustomerQuotationPayload::validate($request_data);
        } catch (InvalidArgumentException $e) {
            throw new RestException(400, $e->getMessage());
        }
        require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
        require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
        $company = new Societe($this->db);
        $contact = new Contact($this->db);
        if ($company->fetch($d['customer_id']) <= 0
            || (int) $company->entity !== (int) $conf->entity
            || !in_array((int) $company->client, [1,2,3], true)
            || (int) $company->status !== 1
            || $contact->fetch($d['contact_id']) <= 0
            || (int) $contact->socid !== $d['customer_id']
            || (int) $contact->statut !== 1
            || !DolibarrApi::_checkAccessToResource('societe', $d['customer_id'])
            || !DolibarrApi::_checkAccessToResource('contact', $d['contact_id'])) {
            throw new RestException(403, 'Customer or contact access denied');
        }
        try {
            $existing = $this->quotationRead($d['quote_uuid']);
        } catch (Throwable $e) {
            throw new RestException(409, 'Quotation lookup could not be verified');
        }
        if ($existing !== null) {
            throw new RestException(409, 'Quotation UUID already exists');
        }
        try {
            return CustomerQuotationWriter::create($this->db, $user, $d,
                function ($expected, $id) {
                    $saved = $this->quotationRead($expected['quote_uuid']);
                    if ($saved === null) {
                        throw new RuntimeException('Quotation readback missing');
                    }
                    return CustomerQuotationVerifier::verify($expected, $saved, $id);
                });
        } catch (Throwable $e) {
            dol_syslog('Chipaxia quotation creation failed: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine(), LOG_ERR);
            throw new RestException(500, 'Quotation creation failed; reconcile before retry');
        }
    }

    /**
     * Validate an explicitly approved quotation.
     * @param string $uuid
     * @param array $request_data
     * @return array
     * @url POST /customerquotations/{uuid}/validate
     */
    public function validateCustomerQuotation($uuid, $request_data = null)
    {
        $user = $this->quotationUser(true);
        if (!$user->hasRight('chipaxia', 'customerquotation', 'approve')
            || !$user->hasRight('propal', 'valider')) {
            throw new RestException(403, 'Quotation approval denied');
        }
        if (!is_array($request_data) || ($request_data['quote_uuid'] ?? null) !== $uuid) {
            throw new RestException(400, 'Quotation identity mismatch');
        }
        require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
        try {
            $saved = $this->quotationRead($uuid);
            if (!$saved || $saved['proposal_status'] !== 0) {
                throw new RuntimeException('Quotation is not a draft');
            }
            CustomerQuotationVerifier::verify($request_data, $saved, $saved['proposal_id']);
            $proposal = new Propal($this->db);
            if ($proposal->fetch($saved['proposal_id']) <= 0 || (int)$proposal->statut !== 0) {
                throw new RuntimeException('Draft unavailable');
            }
            if ($proposal->valid($user) <= 0) {
                throw new RuntimeException('Native validation failed');
            }
            $validated = $this->quotationRead($uuid);
            if (!$validated || $validated['proposal_id'] !== $saved['proposal_id']
                || $validated['proposal_status'] !== 1
                || empty($validated['proposal_reference'])
                || str_starts_with($validated['proposal_reference'], '(PROV')) {
                throw new RuntimeException('Validation result uncertain');
            }
            return $validated;
        } catch (Throwable $e) {
            dol_syslog('Chipaxia quotation validation failed: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine(), LOG_ERR);
            throw new RestException(409, 'Quotation validation not confirmed; reconcile before retry');
        }
    }
}
