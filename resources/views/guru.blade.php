<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="school-hosted-web" content="{{ config('school.hosted_web') ? '1' : '0' }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/logo-ma.png') }}">
    <title>Akidah Akhlak MA · Ruang Guru</title>
    @php
        $file = public_path('build-guru/.vite/manifest.json');
        $entry = is_file($file) ? (json_decode(file_get_contents($file),true)['index.html'] ?? null) : null;
    @endphp
    @foreach($entry['css'] ?? [] as $css)
        <link rel="stylesheet" href="{{ asset('build-guru/'.$css) }}">
    @endforeach
    <link rel="stylesheet" href="{{ asset('arab/arab.css?v=20261211-1') }}">
    <script defer src="{{ asset('arab/arab.js?v=20261211-1') }}"></script>
</head>
<body>
    @if($entry)
        <div id="app"></div>
        <script type="module" src="{{ asset('build-guru/'.$entry['file']) }}"></script>
    @else
        <p>Jalankan <code>npm ci</code> dan <code>npm run build:guru</code> dari folder proyek.</p>
    @endif
</body>
</html>
