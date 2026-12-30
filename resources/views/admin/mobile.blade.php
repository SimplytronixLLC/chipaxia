<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#0b1220"><meta name="apple-mobile-web-app-capable" content="yes"><link rel="manifest" href="/mobile-admin-assets/manifest.webmanifest"><link rel="apple-touch-icon" href="/mobile-admin-assets/icon-192.png"><link rel="stylesheet" href="/mobile-admin-assets/app.css"><title>Chipaxia Admin</title></head><body>
<header><img src="/images/chipaxia-logo-dark-bg.png" alt="Chipaxia"><form method="post" action="{{ route('logout') }}">@csrf<button>Sign out</button></form></header>
<main><h1>Admin command centre</h1><p id="status" role="status">Loading live figures…</p><button id="refresh" type="button">Refresh</button>
<section class="metrics" aria-label="Business metrics">
@foreach(['rfqs'=>'Open RFQs','overdue_rfqs'=>'Overdue RFQs','accounts'=>'Pending accounts','quotations'=>'Draft quotations','orders'=>'Vendor orders (all)','tickets'=>'Open support tickets','failed'=>'ERP failures','uncertain'=>'ERP uncertain writes','support_delivery'=>'Support delivery issues'] as $key=>$label)
<a href="{{ match($key){'rfqs','overdue_rfqs'=>'/admin/rfqs','accounts'=>'/admin/users','quotations'=>'/admin/quotations','orders'=>'/admin/vendor-orders','tickets'=>'/admin/support','support_delivery'=>'/admin/support/deliveries',default=>'/admin/erp'} }}"><strong data-metric="{{ $key }}">—</strong><span>{{ $label }}</span></a>
@endforeach
</section><h2>Business workspace</h2><nav class="modules">
@foreach(['RFQ queue'=>'rfqs','Sales quotations'=>'quotations','Supplier offers'=>'supplier-offers','Buyer & vendor accounts'=>'users','Vendor network'=>'vendor-network','Vendor orders'=>'vendor-orders','Vendor finance'=>'vendor-finance','Stock submissions'=>'submissions','Parts catalog'=>'parts','Surplus inventory'=>'surplus','Alternate parts'=>'replacements','New part candidates'=>'candidates','Data collection'=>'harvest','ERP integration'=>'erp','Support tickets'=>'support','Knowledge base'=>'knowledge-base','Support delivery monitoring'=>'support/deliveries','Desktop overview'=>''] as $label=>$path)
<a href="/admin{{ $path ? '/'.$path : '' }}">{{ $label }} <span aria-hidden="true">›</span></a>
@endforeach
</nav><h2>Account & installation</h2><p>On iPhone, open in Safari, choose Share → Add to Home Screen. Internet access is required.</p><a href="/settings/profile">Account settings</a></main><script src="/mobile-admin-assets/app.js" defer></script></body></html>
