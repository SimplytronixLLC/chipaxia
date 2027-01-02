<?php
namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class HistoricalRecovery
{
    public function extract(string $items): array
    {
        preg_match_all('/\bMFG\s*:\s*([^\r\n]+?)\s+PN\s*:\s*([A-Za-z0-9][A-Za-z0-9._+\/\-]*)\s+QTY\s*:\s*([1-9][0-9]{0,14})(?![0-9.,])/i', $items, $matches, PREG_SET_ORDER);
        return array_map(static fn ($m) => ['manufacturer'=>trim($m[1]), 'part_number'=>$m[2], 'quantity'=>$m[3]], $matches);
    }

    public function run(int $importId, bool $apply = false): array
    {
        if (!config('medhoryn.enabled') || config('medhoryn.outreach')) {
            throw new RuntimeException('Recovery requires enabled imports and disabled outreach.');
        }
        $counts = ['rows'=>0,'candidates'=>0,'added'=>0,'duplicates'=>0,'unparsed'=>0];
        DB::table('medhoryn_source_rows')->where('import_id',$importId)->chunkById(100, function ($rows) use (&$counts,$apply,$importId) {
            DB::transaction(function () use ($rows,&$counts,$apply,$importId) {
                foreach ($rows as $row) {
                    $counts['rows']++;
                    $p=json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);
                    $flat=array_combine(array_map(static fn($h)=>strtolower(trim($h," \t\r\n\"")), $p['headers']),$p['values']);
                    $nested=json_decode((string)($flat['source records']??''),true);
                    $sources=is_array($nested)&&array_is_list($nested)&&$nested ? $nested : [$flat];
                    $found=false;
                    foreach ($sources as $source) {
                        if (!is_array($source)) continue;
                        $source=array_change_key_case($source,CASE_LOWER);
                        $get=static function($key) use ($source) { $v=$source[$key]??''; return is_array($v)?(count($v)===1?(string)reset($v):''):(string)$v; };
                        foreach ($this->extract($get('items')) as $item) {
                            if (!$row->contact_id || mb_strlen($item['manufacturer'])>255 || mb_strlen($item['part_number'])>255) continue;
                            $found=true; $counts['candidates']++;
                            $order=$get('order #'); $quote=$get('quote #'); $date=substr($get('added'),0,10);
                            $validDate=preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)&&checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4));
                            $reference=trim(($order!==''?'Order '.$order:'').' '.($quote!==''?'Quote '.$quote:''));
                            $fingerprint=hash('sha256',json_encode(['recovery-v1',$row->contact_id,$order,$quote,$get('added'),$item,$get('status')],JSON_THROW_ON_ERROR));
                            if (DB::table('medhoryn_requirements')->where('source_fingerprint',$fingerprint)->exists()) { $counts['duplicates']++; continue; }
                            if (!$apply) continue;
                            $n=DB::table('medhoryn_requirements')->insertOrIgnore($item+['contact_id'=>$row->contact_id,'import_id'=>$importId,'requirement_date'=>$validDate?$date:null,'historical_status'=>mb_substr($get('status'),0,80)?:null,'source_reference'=>mb_substr($reference,0,255)?:null,'remarks'=>null,'target_price_usd'=>null,'quoted_price_usd'=>null,'source_fingerprint'=>$fingerprint,'created_at'=>now(),'updated_at'=>now()]);
                            $counts['added']+=$n; $counts['duplicates']+=1-$n;
                        }
                    }
                    if (!$found) $counts['unparsed']++;
                }
            });
        });
        return $counts;
    }
}
