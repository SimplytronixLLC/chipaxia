
<?php

final class CustomerQuotationPdf
{
    public static function render(array $saved, $proposal, $contact = null): string
    {
        global $mysoc, $conf;

        require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

        $pdf = pdf_getInstance(array(297, 210));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->AddPage('L', 'A4');

        $e = static fn($v): string =>
            htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $money = static fn($v, $places = 2): string =>
            number_format((float)$v, $places, '.', ',');

        $pdf->SetTitle('Quotation '.$saved['proposal_reference']);

        // Secure company logo loading.
        $root = realpath(($conf->mycompany->dir_output ?? '').'/logos');

        $logo = $root && !empty($mysoc->logo)
            ? realpath($root.'/'.basename($mysoc->logo))
            : false;

        // Center company logo.
        $logoRendered = false;
        if (
            $logo
            && str_starts_with($logo, $root.DIRECTORY_SEPARATOR)
            && is_file($logo)
            && in_array(
                strtolower(pathinfo($logo, PATHINFO_EXTENSION)),
                ['png', 'jpg', 'jpeg'],
                true
            )
            && filesize($logo) <= 2097152
        ) {
            $dimensions = @getimagesize($logo);

            if ($dimensions && $dimensions[0] > 0 && $dimensions[1] > 0) {
                $scale = min(
                    60 / $dimensions[0],
                    20 / $dimensions[1]
                );

                $logoWidth = $dimensions[0] * $scale;
                $logoHeight = $dimensions[1] * $scale;

                $logoX = ($pdf->getPageWidth() - $logoWidth) / 2;

                $pdf->Image(
                    $logo,
                    $logoX,
                    12,
                    $logoWidth,
                    $logoHeight
                );

                $pdf->SetXY(12, 12 + $logoHeight + 3);
                $logoRendered = true;
            }
        }

        // Company address.
        $companyAddress = array_filter([
            $mysoc->address ?? '',
            trim(
                ($mysoc->town ?? '').', '.
                (($mysoc->state ?? '') === 'Delaware' && ($mysoc->country_code ?? '') === 'US' ? 'DE' : ($mysoc->state ?? '')).' '.
                ($mysoc->zip ?? '')
            ),
            $mysoc->country ?? ''
        ]);

        // Company contact details.
        $companyContact = array_filter([
            $mysoc->phone ?? '',
            'rfq@simplytronix.com'
        ]);

        $website = trim((string)($mysoc->url ?? ''));
        if (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(parse_url($website, PHP_URL_SCHEME), ['http', 'https'], true)) {
            $website = 'https://chipaxia.com';
        }
        $websiteLabel = preg_replace('~^https?://~i', '', $website);

        // Customer information.
        $customer = $proposal->thirdparty;

        $address = array_filter([
            $customer->address ?? '',
            trim(
                ($customer->town ?? '').' '.
                ($customer->zip ?? '')
            ),
            $customer->country ?? ''
        ]);

        $contactDetails = array_filter([
            trim(($contact->firstname ?? '').' '.($contact->lastname ?? '')),
            $contact->email ?? '',
            ($contact->phone_pro ?? '') ?: ($contact->phone_mobile ?? ''),
        ], static fn($value) => trim((string)$value) !== '');

        $issued = !empty($proposal->date)
            ? dol_print_date($proposal->date, '%Y-%m-%d')
            : '';

        // Centered company header.
        $html = '<div style="text-align:center;">'
            .($logoRendered ? '' :
                '<span style="font-size:20pt;font-weight:bold;color:#B65309;">'
                .$e(strtoupper($mysoc->name ?? 'CHIPAXIA'))
                .'</span><br>')
            .'<span style="font-size:9pt;color:#242424;">'
            .$e(implode(', ', $companyAddress))
            .'<br>'
            .$e(implode(' | ', $companyContact))
            .'<br>'
            .'<a href="'.$e($website).'" '
            .'style="color:#B65309;text-decoration:none;">'
             .$e($websiteLabel)
            .'</a>'
            .'</span>'
            .'</div>';

        // Quotation heading.
        $html .= '<hr style="color:#F58220;">'
            .'<h1 style="text-align:center;color:#242424;font-size:16pt;">'
            .'QUOTATION'
            .'</h1>';

        // Customer and quotation details.
        $html .= '<table cellpadding="4">'
            .'<tr>'
            .'<td width="55%">'
            .'<b style="color:#B65309;">PREPARED FOR</b><br>'
            .'<b>'.$e($customer->name ?? '').'</b><br>'
            .($contactDetails ? nl2br($e(implode("\n", $contactDetails))).'<br>' : '')
            .nl2br($e(implode("\n", $address)))
            .'</td>'
            .'<td width="45%" align="right" style="text-align:right;">'
	    .'<b style="color:#B65309;">QUOTATION DETAILS</b><br>'
            .'<b>'.$e($saved['proposal_reference']).'</b><br>'
            .'RFQ: '.$e($saved['rfq_reference'])
            .($issued !== ''
                ? '<br>Quotation date: '.$e($issued)
                : '')
            .'<br>Valid until: '.$e($saved['valid_until'])
            .'<br>Currency: USD'
            .'</td>'
            .'</tr>'
            .'</table><br>';

        // Product table.
        $html .= '<table border="1" cellpadding="4" cellspacing="0">'
            .'<thead>'
            .'<tr style="background-color:#242424;color:#ffffff;">';

        $headers = [
            'Part number'  => 13,
            'Manufacturer' => 14,
            'Qty (PCS)'    => 7,
            'Date code'    => 8,
            'Lead time'    => 9,
            'Condition'    => 12,
            'Packaging'    => 10,
            'Unit USD'     => 10,
            'Tax %'        => 6,
            'Net USD'      => 11
        ];

        $widths = array_values($headers);

        foreach ($headers as $label => $width) {
            $html .= '<th width="'.$width.'%" '
                .'style="font-weight:bold;text-align:center;">'
                .$e($label)
                .'</th>';
        }

        $html .= '</tr></thead>';

        foreach ($saved['lines'] as $i => $line) {

            $background = $i % 2 ? '#ffffff' : '#FFF5EB';

            $html .= '<tr nobr="true" '
                .'style="background-color:'.$background.';">';

            $values = [
                $line['part_number'],
                $line['manufacturer'],
                $line['quantity'],
                $line['date_code'],
                $line['lead_time'],
                $line['part_condition'],
                $line['packaging'] ?? '—',
                $money($line['unit_price'], 4),
                $money($line['tax_rate']),
                $money($line['net'])
            ];

            foreach ($values as $j => $value) {

                $alignment = in_array($j, [7, 8, 9], true)
                    ? 'right'
                    : (in_array($j, [2, 3, 4, 6], true)
                        ? 'center'
                        : 'left');

                $html .= '<td width="'.$widths[$j].'%" '
                    .'style="text-align:'.$alignment.';">'
                    .$e($value)
                    .'</td>';
            }

            $html .= '</tr>';
        }

        $html .= '</table><br><br>';

        // Commercial terms and quotation totals.
        $html .= '<table cellpadding="5" nobr="true">'
            .'<tr>'
            .'<td width="60%">'
            .'<b style="color:#B65309;">COMMERCIAL TERMS</b><br>'
            .nl2br($e($saved['public_terms']))
            .'</td>'
            .'<td width="40%">'
            .'<table cellpadding="4">'
            .'<tr>'
            .'<td width="55%">Subtotal USD</td>'
            .'<td width="45%" align="right">'
            .$money($saved['net'])
            .'</td>'
            .'</tr>'
            .'<tr>'
            .'<td>Tax USD</td>'
            .'<td align="right">'
            .$money($saved['tax'])
            .'</td>'
            .'</tr>'
            .'<tr style="background-color:#242424;color:#ffffff;">'
            .'<td><b>TOTAL USD</b></td>'
            .'<td align="right"><b>'
            .$money($saved['gross'])
            .'</b></td>'
            .'</tr>'
            .'</table>'
            .'</td>'
            .'</tr>'
            .'</table>';

        // Centered closing information.
        $html .= '<br><hr style="color:#F58220;">'
            .'<p style="text-align:center;font-size:8pt;color:#595959;">'
            .'Availability is subject to final confirmation at the time of order.'
            .'<br>'
            .'<a href="'.$e($website).'" style="color:#B65309;">'
             .$e($websiteLabel)
            .'</a>'
            .'</p>';

        $pdf->writeHTML($html, true, false, true, false, '');

        $bytes = $pdf->Output('quotation.pdf', 'S');

        if (
            !is_string($bytes)
            || !str_starts_with($bytes, '%PDF-')
            || strlen($bytes) > 10485760
        ) {
            throw new RuntimeException('Invalid custom PDF');
        }

        return $bytes;
    }
}
