<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Support\SeoEligibility;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeoAudit extends Command
{
    protected $signature = 'seo:audit {--json : Output JSON}';

    protected $description = 'Report catalog SEO eligibility and data quality without modifying records';

    public function handle(): int
    {
        $total = Part::count();
        $eligible = SeoEligibility::query()->count();
        $duplicates = DB::table('parts')
            ->selectRaw('LOWER(TRIM(manufacturer)) as normalized_manufacturer, LOWER(TRIM(part_number)) as normalized_mpn, COUNT(*) as total')
            ->groupByRaw('LOWER(TRIM(manufacturer)), LOWER(TRIM(part_number))')
            ->havingRaw('COUNT(*) > 1');
        $metrics = [
            'catalog_parts' => $total,
            'eligible_products' => $eligible,
            'excluded_products' => $total - $eligible,
            'eligibility_percent' => $total ? round(100 * $eligible / $total, 2) : 0,
            'missing_manufacturer' => Part::whereRaw("TRIM(COALESCE(manufacturer, '')) = ''")->count(),
            'short_description' => Part::whereRaw("LENGTH(TRIM(COALESCE(description, ''))) < 30")->count(),
            'missing_datasheet' => Part::whereRaw("TRIM(COALESCE(datasheet_url, '')) = ''")->count(),
            'missing_package' => Part::whereRaw("TRIM(COALESCE(package_type, '')) = ''")->count(),
            'normalized_duplicate_groups' => DB::query()->fromSub($duplicates, 'duplicate_groups')->count(),
            'eligible_manufacturers' => SeoEligibility::query()->distinct()->count('manufacturer'),
            'eligible_categories' => SeoEligibility::query()->whereNotNull('category')->where('category', '<>', '')->distinct()->count('category'),
            'product_sitemap_id_ranges' => (int) ceil(SeoEligibility::query()->max('id') / 10000),
        ];
        if ($this->option('json')) {
            $this->line(json_encode($metrics, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Metric', 'Value'], collect($metrics)->map(fn ($value, $key) => [$key, $value])->values()->all());
        }

        return self::SUCCESS;
    }
}
