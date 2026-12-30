<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($name) ? $name.' electronic components' : ucfirst($type).' directory' }} | Chipaxia</title>
    <meta name="description" content="{{ isset($name) ? 'Explore '.$name.' component specifications and request current sourcing availability.' : 'Browse Chipaxia electronic components by '.$type.'.' }}">
    <link rel="canonical" href="{{ isset($name) ? \App\Support\PageSeo::canonicalRoute('seo.directory.show', ['type' => $type, 'name' => $name] + (request()->integer('page', 1) > 1 ? ['page' => request()->integer('page')] : [])) : \App\Support\PageSeo::canonicalRoute('seo.directory.index', ['type' => $type] + (request()->integer('page', 1) > 1 ? ['page' => request()->integer('page')] : [])) }}">
    <style>
        body{font:16px/1.6 system-ui,sans-serif;color:#17243b;background:#f6f8fb;margin:0}header,footer{background:#142238;color:white;padding:20px}header a,footer a{color:white}main{max-width:1100px;margin:auto;padding:24px}a{color:#174c85}li{margin:12px 0}nav a{margin-right:18px}article{background:white;border:1px solid #dce2eb;border-radius:8px;padding:16px;margin:12px 0}
    </style>
</head>
<body>
<header><nav><a href="{{ route('home') }}">Chipaxia</a><a href="{{ route('catalog.index') }}">Catalog</a><a href="{{ route('seo.directory.index', ['type'=>'manufacturers']) }}">Manufacturers</a><a href="{{ route('seo.directory.index', ['type'=>'categories']) }}">Categories</a><a href="{{ route('rfq.create') }}">Request a quote</a></nav></header>
<main>
    <h1>{{ $name ?? ucfirst($type) }}</h1>
    <p>Explore electronic component specifications and sourcing options. Stock, pricing and lead times are subject to confirmation.</p>
    @isset($groups)
        <ul>
            @foreach($groups as $group)
                <li>
                    @if(!str_contains($group->{$field}, '/'))
                        <a href="{{ route('seo.directory.show', ['type'=>$type, 'name'=>$group->{$field}]) }}">{{ $group->{$field} }}</a>
                    @else
                        <a href="{{ route('catalog.index', ['q'=>$group->{$field}]) }}">{{ $group->{$field} }}</a>
                    @endif
                    ({{ number_format($group->total) }} parts)
                </li>
            @endforeach
        </ul>
        @if($groups->previousPageUrl()) <a href="{{ $groups->previousPageUrl() }}">Previous</a> @endif
        @if($groups->nextPageUrl()) <a href="{{ $groups->nextPageUrl() }}">Next</a> @endif
    @endisset
    @isset($parts)
        @foreach($parts as $part)
            <article><h2><a href="{{ route('catalog.show', ['part'=>$part->id]) }}">{{ $part->part_number }}</a></h2>
            <p>{{ $part->manufacturer }} · {{ $part->category }}</p><p>{{ $part->description }}</p></article>
        @endforeach
        @if($parts->previousPageUrl()) <a href="{{ $parts->previousPageUrl() }}">Previous</a> @endif
        @if($parts->nextPageUrl()) <a href="{{ $parts->nextPageUrl() }}">Next</a> @endif
    @endisset
</main>
<footer><a href="{{ route('contact.create') }}">Contact Chipaxia</a></footer>
</body>
</html>
