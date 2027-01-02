<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Erp\DolibarrClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

final class QuotationEmailController extends Controller
{
    public function send(Request $request, int $quotation, DolibarrClient $client): RedirectResponse
    {
        $data = $request->validate([
            'confirmed' => 'required|accepted', 'recipient' => 'required|email:rfc|max:254',
            'subject' => 'required|string|max:200|not_regex:/[\\r\\n]/',
            'body' => 'required|string|max:12000', 'pdf_sha256' => 'required|regex:/^[a-f0-9]{64}$/D',
        ]);
        abort_unless(config('erp.enabled') && config('erp.quotation_email_enabled', false), 503);
        abort_unless(config('mail.mailers.'.config('mail.default').'.transport') === 'smtp', 503);
        $snapshot = DB::table('sales_quotations')->where('id', $quotation)->first();
        abort_unless($snapshot !== null, 404);
        abort_unless($snapshot->status === 'approved' && $snapshot->erp_validation_status === 'validated'
            && $snapshot->erp_sync_status === 'synced' && $snapshot->erp_payload && $snapshot->external_key
            && $snapshot->valid_until >= now()->format('Y-m-d'), 409);
        try {
            $saved = $client->customerQuotation($snapshot->external_key);
            if (! $saved || ($saved['proposal_status'] ?? null) !== 1
                || ($saved['proposal_reference'] ?? null) !== $snapshot->erp_reference) {
                throw new \RuntimeException('ERP quotation changed.');
            }
            require_once base_path('integrations/dolibarr/CustomerQuotationVerifier.php');
            $saved['proposal_status'] = 0;
            \CustomerQuotationVerifier::verify(json_decode($snapshot->erp_payload, true, 512, JSON_THROW_ON_ERROR), $saved, (int) $snapshot->erp_proposal_id);
        } catch (\Throwable) {
            return back()->withErrors(['email' => 'ERP quotation could not be verified. No email sent.']);
        }
        [$id,$bytes,$name] = DB::transaction(function () use ($request, $quotation, $data, $snapshot) {
            $q = DB::table('sales_quotations')->where('id', $quotation)->lockForUpdate()->first();
            abort_unless($q !== null, 404);
            abort_unless($q->erp_payload === $snapshot->erp_payload && $q->external_key === $snapshot->external_key && $q->erp_reference === $snapshot->erp_reference && $q->erp_proposal_id === $snapshot->erp_proposal_id && $q->valid_until >= now()->format('Y-m-d'), 409);
            abort_unless($q->status === 'approved' && $q->erp_validation_status === 'validated'
                && $q->external_key && preg_match('/^[a-f0-9-]{36}$/D', $q->external_key)
                && strcasecmp($q->customer_email, $data['recipient']) === 0, 409);
            abort_if(DB::table('quotation_email_deliveries')->where('sales_quotation_id', $quotation)->exists(), 409);
            $disk = Storage::disk('local');
            $path = 'private-quotation-pdfs/'.$q->external_key.'.pdf';
            abort_unless($disk->exists($path), 409);
            $bytes = $disk->get($path);
            $event = DB::table('sales_quotation_events')->where('sales_quotation_id', $quotation)->where('event', 'pdf_generated')->latest('id')->first();
            $details = $event ? json_decode($event->details, true) : [];
            abort_unless(is_string($bytes) && strlen($bytes) <= 10485760 && str_starts_with($bytes, '%PDF-')
                && ($details['reference'] ?? null) === $q->erp_reference
                && ($details['sha256'] ?? null) === $data['pdf_sha256']
                && hash_equals($data['pdf_sha256'], hash('sha256', $bytes)), 409);
            $id = DB::table('quotation_email_deliveries')->insertGetId([
                'sales_quotation_id' => $quotation, 'authorized_by' => $request->user()->id, 'recipient' => $data['recipient'],
                'subject' => $data['subject'], 'body' => $data['body'], 'pdf_sha256' => $data['pdf_sha256'],
                'status' => 'write_uncertain', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$id, $bytes, preg_replace('/[^A-Za-z0-9._-]/', '_', $q->erp_reference).'.pdf'];
        });
        try {
            $sent = Mail::raw($data['body'], function ($message) use ($data, $bytes, $name) {
                $message->to($data['recipient'])->subject($data['subject'])->attachData($bytes, $name, ['mime' => 'application/pdf']);
                $email = $message->getSymfonyMessage();
                $html = self::formatBody($data['body']);
                $logo = public_path('images/chipaxia-logo.png');
                if (is_readable($logo)) {
                    $email->embedFromPath($logo, 'chipaxia-logo', 'image/png');
                    $html = str_replace('<div style="font-size:24px;font-weight:bold">CHIPAXIA</div>', '<img src="cid:chipaxia-logo" alt="CHIPAXIA" width="160" style="display:block;width:160px;height:auto;margin:0 auto 8px">', $html);
                }
                $email->html($html);
            });
            if (! $sent) {
                throw new \RuntimeException('Mail transport did not confirm submission.');
            }
            DB::transaction(function () use ($id, $quotation, $request) {
                DB::table('quotation_email_deliveries')->where('id', $id)->where('status', 'write_uncertain')->update([
                    'status' => 'submitted', 'sent_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('sales_quotation_events')->insert([
                    'sales_quotation_id' => $quotation, 'actor_id' => $request->user()->id, 'event' => 'email_submitted',
                    'details' => json_encode(['delivery_id' => $id], JSON_THROW_ON_ERROR), 'created_at' => now(),
                ]);
            });
        } catch (\Throwable) {
            return back()->withErrors(['email' => 'Delivery uncertain. Check mail records before any resend.']);
        }

        return redirect()->route('admin.quotations.index');
    }

    private static function formatBody(string $body): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $blocks = preg_split('/\n[ \t]*\n/', str_replace(["\r\n", "\r"], "\n", $body));
        $rows = [];
        $details = [];
        $parts = [];
        $inserted = false;
        foreach ($blocks ?: [] as $block) {
            $lines = explode("\n", $block);
            $labels = ['Part Number', 'Manufacturer', 'Quantity', 'Date Code', 'Lead Time', 'Condition', 'Packaging', 'Unit Price', 'Line Subtotal', 'Tax', 'Line Total'];
            $values = [];
            $taxLabel = '';
            if (count($lines) === 12 && preg_match('/^Line [0-9]+$/D', $lines[0])) {
                foreach ($labels as $i => $label) {
                    $pattern = $label === 'Tax' ? '/^(Tax \([0-9]+\.[0-9]{2}%\)): (.*)$/D' : '/^('.preg_quote($label, '/').'): (.*)$/D';
                    if (! preg_match($pattern, $lines[$i + 1], $m)) {
                        break;
                    }
                    $values[] = $m[2];
                    if ($label === 'Tax') {
                        $taxLabel = $m[1];
                    }
                }
            }
            if (count($values) === 11) {
                $row = '<tr>';
                foreach ([0, 1, 2, 3, 7, 10] as $i) {
                    $v = $values[$i];
                    if ($i >= 7) {
                        $v = preg_replace('/^USD /', '', $v);
                    }
                    $row .= '<td style="border:1px solid #cbd5e1;padding:8px;font-size:13px;vertical-align:top;text-align:'.(in_array($i, [2, 7, 10], true) ? 'right' : 'left').';'.($i === 0 ? 'font-weight:bold;' : '').'">'.$e($v).'</td>';
                }
                $rows[] = $row.'</tr>';
                $details[] = ['part' => $e($values[0]), 'html' => '<div>Lead Time: '.$e($values[4]).'</div><div>Condition: '.$e($values[5]).'</div><div>Packaging: '.$e($values[6]).'</div>'];
                if (! $inserted) {
                    $parts[] = null;
                    $inserted = true;
                }

                continue;
            }
            $lines = array_values(array_filter($lines, static fn ($line) => ! str_starts_with($line, 'Customer: ')));
            $block = implode("\n", $lines);
            if ($block === '') {
                continue;
            }
            $heading = str_starts_with($block, 'Payment Terms:') ? '<p style="font-size:14px;font-weight:bold;color:#12304c;margin:16px 0 6px">Commercial terms</p>' : '';
            $p = '';
            foreach ($lines as $line) {
                $p .= str_starts_with($line, 'Grand Total:') ? '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:400;color:#1f2937;line-height:21px;margin-top:4px">'.$e($line).'</div>' : '<div>'.$e($line).'</div>';
            }
            $parts[] = $heading.'<div style="margin:0 0 14px;font-size:14px;line-height:1.5">'.$p.'</div>';
        }
        $table = '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:8px 0 14px"><thead><tr>';
        foreach (['Part #', 'MFG', 'Qty', 'Date Code', 'Price (USD)', 'Total (USD)'] as $i => $label) {
            $table .= '<th style="background:#edf2f7;color:#12304c;border:1px solid #cbd5e1;padding:8px;font-size:12px;text-align:'.(in_array($i, [2, 4, 5], true) ? 'right' : 'left').'">'.$label.'</th>';
        }
        $table .= '</tr></thead><tbody>'.implode('', $rows).'</tbody></table><p style="font-size:14px;font-weight:bold;color:#12304c;margin:12px 0 6px">Additional Information</p>'.implode('', array_map(static fn ($d) => '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:400;line-height:21px;margin:0 0 12px">'.(count($details) > 1 ? '<div>'.$d['part'].'</div>' : '').$d['html'].'</div>', $details));
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-family:Arial,Helvetica,sans-serif;color:#1f2937;background:#ffffff"><tr><td align="center"><table role="presentation" width="720" cellpadding="0" cellspacing="0" style="width:100%;max-width:720px;border:1px solid #e2e8f0"><tr><td align="center" bgcolor="#ffffff" style="padding:18px;color:#12304c;border-bottom:1px solid #e2e8f0"><div style="font-size:24px;font-weight:bold">CHIPAXIA</div><div style="font-size:11px">Network-Driven Semiconductor Sourcing</div></td></tr><tr><td style="padding:20px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:21px"><div style="font-size:20px;font-weight:bold;color:#12304c;margin-bottom:16px">Sales Quotation</div>';
        foreach ($parts as $part) {
            $html .= $part ?? $table;
        }

        return $html.'</td></tr><tr><td align="center" bgcolor="#12304c" style="padding:16px;color:#ffffff;font-size:11px;line-height:1.6"><strong>CHIPAXIA</strong><br><a style="color:#ffffff" href="https://chipaxia.com">www.chipaxia.com</a><br><a style="color:#ffffff" href="mailto:rfq@simplytronix.com">rfq@simplytronix.com</a> | +1 302-613-4473<br>1007 N Orange St, Wilmington, DE 19801, USA</td></tr></table></td></tr></table>';
    }
}
