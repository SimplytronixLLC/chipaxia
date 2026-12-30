@php
    $routeName = request()->route()?->getName();
    $product = request()->route('part');
    $props = $page['props'] ?? [];
@endphp
@if($routeName === 'catalog.show' && $product instanceof \App\Models\Part)
    <main id="catalog-fallback">
        <nav><a href="{{ route('home') }}">Home</a> / <a href="{{ route('catalog.index') }}">Catalog</a></nav>
        <h1>{{ $product->part_number }}</h1>
        <p>{{ $product->manufacturer }}</p>
        <p><a href="{{ route('seo.directory.index', ['type'=>'manufacturers']) }}">Browse manufacturers</a> · <a href="{{ route('seo.directory.index', ['type'=>'categories']) }}">Browse categories</a></p>
        <p>{{ $product->description }}</p>
        <dl>
            @foreach(['Category' => $product->category, 'Package' => $product->package_type, 'Lifecycle' => $product->lifecycle_status] as $label => $value)
                @if(filled($value))
                    <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                @endif
            @endforeach
            @foreach($product->specifications ?? [] as $label => $value)
                @if(is_scalar($value) && filled($value))
                    <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                @endif
            @endforeach
        </dl>
        @if($product->datasheet_url && in_array(parse_url($product->datasheet_url, PHP_URL_SCHEME), ['http', 'https'], true))
            <p><a href="{{ $product->datasheet_url }}">Datasheet</a></p>
        @endif
        <p>Stock, pricing and lead times are subject to confirmation.</p>
        <p><a href="{{ route('rfq.create', ['part' => $product->part_number]) }}">Request supply for this MPN</a></p>
        @if(!empty($props['related_parts']))
            <h2>Related components</h2>
            <ul>
                @foreach($props['related_parts'] as $related)
                    <li><a href="{{ route('catalog.show', ['part' => $related['id']]) }}">{{ $related['part_number'] }} — {{ $related['manufacturer'] }}</a></li>
                @endforeach
            </ul>
        @endif
    </main>
@elseif($routeName === 'catalog.index')
    <main id="catalog-fallback">
        <h1>Electronic components catalog</h1>
        <p>Explore component specifications and request current availability.</p>
        <ul>
            @foreach($props['parts']['data'] ?? [] as $item)
                <li><a href="{{ route('catalog.show', ['part' => $item['id']]) }}">{{ $item['part_number'] }} — {{ $item['manufacturer'] }}</a></li>
            @endforeach
        </ul>
        @if(!empty($props['parts']['next_page_url']))
            <a href="{{ $props['parts']['next_page_url'] }}">Next page</a>
        @endif
    </main>
@elseif(in_array($routeName, ['seo.directory.index', 'seo.directory.show'], true))
    <main id="directory-fallback">
        <nav><a href="{{ route('catalog.index') }}">Catalog</a> · <a href="{{ route('seo.directory.index', ['type'=>'manufacturers']) }}">Manufacturers</a> · <a href="{{ route('seo.directory.index', ['type'=>'categories']) }}">Categories</a></nav>
        <h1>{{ $props['name'] ?? ucfirst($props['type']) }}</h1>
        <p>Explore electronic component specifications and sourcing options. Stock, pricing and lead times are subject to confirmation.</p>
        <ul>
            @foreach($props['groups']['data'] ?? [] as $group)
                <li><a href="{{ $group['url'] }}">{{ $group['name'] }}</a> ({{ number_format($group['total']) }} parts)</li>
            @endforeach
            @foreach($props['parts']['data'] ?? [] as $item)
                <li><a href="{{ route('catalog.show', ['part'=>$item['id']]) }}">{{ $item['part_number'] }}</a> — {{ $item['manufacturer'] }} · {{ $item['category'] }}<p>{{ $item['description'] }}</p></li>
            @endforeach
        </ul>
        @php($listing = $props['groups'] ?? $props['parts'] ?? [])
        @if(!empty($listing['prev_page_url'])) <a href="{{ $listing['prev_page_url'] }}">Previous</a> @endif
        @if(!empty($listing['next_page_url'])) <a href="{{ $listing['next_page_url'] }}">Next</a> @endif
    </main>
@elseif($routeName === 'home')
    <main id="catalog-fallback">
        <h1>Chipaxia — Semiconductor sourcing</h1>
        <p>Source obsolete, end-of-life and hard-to-find electronic components. Stock, pricing and lead times are subject to confirmation.</p>
        <nav>
            <a href="{{ route('catalog.index') }}">Browse catalog</a>
            <a href="{{ route('seo.directory.index', ['type'=>'manufacturers']) }}">Browse manufacturers</a>
            <a href="{{ route('seo.directory.index', ['type'=>'categories']) }}">Browse categories</a>
            <a href="{{ route('replacements.index') }}">Component cross references</a>
            <a href="{{ route('rfq.create') }}">Request a quote</a>
            <a href="{{ route('contact.create') }}">Contact Chipaxia</a>
        </nav>
    </main>
@endif
