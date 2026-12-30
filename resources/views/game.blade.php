<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Redeye</title>
<meta name="description" content="Smuggle, trade and slip through customs in 30 countries over 30 or 90 days.">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Overpass:wght@500;600;700;900&display=swap">
<link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
</head>
<body>
<div id="app"><noscript>Redeye needs JavaScript to run.</noscript></div>
<dialog id="sheet" aria-labelledby="sheet-title"></dialog>
<div id="say" aria-live="polite"></div>
<script>const BOOT = {{ Illuminate\Support\Js::from($boot) }};</script>
<script src="{{ asset('js/world.js') }}?v={{ filemtime(public_path('js/world.js')) }}"></script>
<script src="{{ asset('js/art.js') }}?v={{ filemtime(public_path('js/art.js')) }}"></script>
<script src="{{ asset('js/scenes.js') }}?v={{ filemtime(public_path('js/scenes.js')) }}"></script>
<script src="{{ asset('js/homes.js') }}?v={{ filemtime(public_path('js/homes.js')) }}"></script>
<script src="{{ asset('js/ui.js') }}?v={{ filemtime(public_path('js/ui.js')) }}"></script>
</body>
</html>
