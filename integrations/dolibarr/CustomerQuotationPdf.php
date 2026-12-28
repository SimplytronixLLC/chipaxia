<?php

final class CustomerQuotationPdf
{
    public static function render(array $saved, $proposal): string
    {
        global $mysoc, $conf;
        require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
        $pdf = pdf_getInstance(array(297,210));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12,12,12);
        $pdf->SetAutoPageBreak(true,15);
        $pdf->SetFont('dejavusans','',9);
        $pdf->AddPage('L','A4');
        $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $money = static fn($v,$places=2): string => number_format((float)$v,$places,'.',',');
        // Only use a locally configured company logo inside the company logo directory.
        $root = realpath(($conf->mycompany->dir_output ?? '').'/logos');
        $logo = $root && !empty($mysoc->logo) ? realpath($root.'/'.basename($mysoc->logo)) : false;
        if ($logo && str_starts_with($logo,$root.DIRECTORY_SEPARATOR) && is_file($logo)
            && in_array(strtolower(pathinfo($logo,PATHINFO_EXTENSION)),['png','jpg','jpeg'],true)
            && filesize($logo)<=2097152) {
            $pdf->Image($logo,12,12,35,18,'','','',true,150,'',false,false,0,'CM',false,false);
            $pdf->SetXY(12,34);
        }
        $company = array_filter([$mysoc->name ?? '',$mysoc->address ?? '',trim(($mysoc->zip ?? '').' '.($mysoc->town ?? '')),$mysoc->country ?? '',$mysoc->phone ?? '',$mysoc->email ?? '']);
        $pdf->SetTitle('Quotation '.$saved['proposal_reference']);
        $customer = $proposal->thirdparty;
        $address = array_filter([$customer->address ?? '', trim(($customer->zip ?? '').' '.($customer->town ?? '')), $customer->country ?? '']);
        $issued = !empty($proposal->date) ? dol_print_date($proposal->date, '%Y-%m-%d') : '';
        $html = '<h1 style="color:#075985">CHIPAXIA &nbsp; | &nbsp; QUOTATION</h1><p>'.$e(implode(' | ',$company)).'<br>www.chipaxia.com</p>'
            .'<table cellpadding="4"><tr><td width="55%"><b>Prepared for</b><br>'.$e($customer->name).'<br>'.nl2br($e(implode("\n",$address)))
            .'</td><td width="45%"><b>'.$e($saved['proposal_reference']).'</b><br>RFQ: '.$e($saved['rfq_reference'])
            .($issued !== '' ? '<br>Quotation date: '.$e($issued) : '').'<br>Valid until: '.$e($saved['valid_until']).'<br>Currency: USD</td></tr></table><br>';
        $html .= '<table border="1" cellpadding="4" cellspacing="0"><thead><tr style="background-color:#075985;color:#ffffff">';
        $headers = ['Part number'=>14,'Manufacturer'=>15,'Qty (PCS)'=>8,'Date code'=>9,'Lead time'=>10,'Condition'=>13,'Unit USD'=>11,'Tax %'=>8,'Net USD'=>12];
        foreach ($headers as $label=>$width) $html .= '<th width="'.$width.'%">'.$e($label).'</th>';
        $html .= '</tr></thead>';
        foreach ($saved['lines'] as $i=>$line) {
            $html .= '<tr nobr="true" style="background-color:'.($i%2?'#ffffff':'#eef5f9').'">';
            $values = [$line['part_number'],$line['manufacturer'],$line['quantity'],$line['date_code'],$line['lead_time'],$line['part_condition'],$money($line['unit_price'],4),$money($line['tax_rate']),$money($line['net'])];
            foreach ($values as $j=>$value) $html .= '<td width="'.array_values($headers)[$j].'%">'.$e($value).'</td>';
            $html .= '</tr>';
        }
        $html .= '</table><br><br><table cellpadding="4" nobr="true"><tr><td width="60%"><b>Commercial terms</b><br>'
            .nl2br($e($saved['public_terms'])).'</td><td width="40%">Subtotal USD: '.$money($saved['net'])
            .'<br>Tax USD: '.$money($saved['tax']).'<br><b>Total USD: '.$money($saved['gross']).'</b></td></tr></table>'
            .'<br><p>Availability is subject to final confirmation at the time of order.</p><p>www.chipaxia.com</p>';
        $pdf->writeHTML($html,true,false,true,false,'');
        $bytes = $pdf->Output('quotation.pdf','S');
        if (!is_string($bytes) || !str_starts_with($bytes,'%PDF-') || strlen($bytes)>10485760) {
            throw new RuntimeException('Invalid custom PDF');
        }
        return $bytes;
    }
}
