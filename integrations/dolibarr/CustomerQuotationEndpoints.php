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
            || (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && !$user->hasRight('propal', 'propal_advance', 'validate'))) {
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
            if ($proposal->fetch($saved['proposal_id']) <= 0 || (int)$proposal->status !== 0) {
                throw new RuntimeException('Draft unavailable');
            }
            if ($proposal->valid($user, 1) <= 0) {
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

    /**
     * Generate and return the official validated quotation PDF.
     * @param string $uuid
     * @param array $request_data
     * @return array
     * @url POST /customerquotations/{uuid}/pdf
     */
    public function generateCustomerQuotationPdf($uuid, $request_data = null)
    {
        global $conf, $langs;
        $user = $this->quotationUser(true);
        if (!$user->hasRight('chipaxia','customerquotation','approve')) {
            throw new RestException(403,'PDF generation denied');
        }
        require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
        try {
            $saved = $this->quotationRead($uuid);
            if (!$saved || $saved['proposal_status'] !== 1 || !is_array($request_data)) {
                throw new RuntimeException('Validated quotation required');
            }
            $draft = $saved;
            $draft['proposal_status'] = 0;
            CustomerQuotationVerifier::verify($request_data,$draft,$saved['proposal_id']);
            $proposal = new Propal($this->db);
            if ($proposal->fetch($saved['proposal_id']) <= 0 || $proposal->fetch_thirdparty() <= 0) {
                throw new RuntimeException('Quotation unavailable');
            }
            // Use only the standard customer-facing proposal template, never a cost report.
            $model = 'cyan';
            if ($proposal->generateDocument($model,$langs,0,0,0) <= 0) {
                throw new RuntimeException('PDF generation failed');
            }
            $root = realpath($conf->propal->multidir_output[$proposal->entity] ?? $conf->propal->dir_output);
            $ref = dol_sanitizeFileName($proposal->ref);
            $file = $root ? realpath($root.'/'.$ref.'/'.$ref.'.pdf') : false;
            if (!$file || !str_starts_with($file,$root.DIRECTORY_SEPARATOR) || !is_file($file)
                || filesize($file) > 10485760 || filesize($file) < 5) {
                throw new RuntimeException('PDF unavailable');
            }
            $bytes = file_get_contents($file);
            if ($bytes === false || !str_starts_with($bytes,'%PDF-')) {
                throw new RuntimeException('Invalid PDF');
            }
            $after = $this->quotationRead($uuid);
            if (!$after || $after !== $saved) throw new RuntimeException('Quotation changed during PDF generation');
            return ['quote_uuid'=>$uuid,'proposal_id'=>$saved['proposal_id'],'proposal_reference'=>$saved['proposal_reference'],
                'pdf_base64'=>base64_encode($bytes),'sha256'=>hash('sha256',$bytes)];
        } catch (Throwable $e) {
            dol_syslog('Chipaxia PDF generation failed: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine(), LOG_ERR);
            throw new RestException(409,'Quotation PDF could not be verified');
        }
    }
}
