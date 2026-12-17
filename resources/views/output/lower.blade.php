<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Output Lower Third — Liturgia Live</title>
<link rel="stylesheet" href="/liturgia/css/liturgia.css?v={{ filemtime(public_path('liturgia/css/liturgia.css')) }}">
<link rel="stylesheet" href="/liturgia/css/notangka.css?v={{ filemtime(public_path('liturgia/css/notangka.css')) }}">
<style>html, body { background: transparent !important; }</style>
@if ($frame)
{{-- Bingkai PNG preset "gambar" — storage/app/public/lower/frame.png (+ frame.json) --}}
<style>
  :root {
    --frame-img: url("{{ $frame['url'] }}");
    --frame-slice: {{ $frame['slice'] }};
    --frame-w: {{ $frame['width'] }};
    --frame-pad: {{ $frame['padding'] }};
    --frame-margin: {{ $frame['margin'] }};
@if ($frame['color'])
    --frame-color: {{ $frame['color'] }};
@endif
@if ($frame['kicker_color'])
    --frame-kicker: {{ $frame['kicker_color'] }};
@endif
  }
</style>
@endif
</head>
<body class="preset-scrim acc-garis wm-none{{ $frame ? ' has-frame' : '' }}">
<div id="lt" class="hidden-anim">
  <div id="lt-box">
    <div id="lt-kicker"></div>
    <div id="lt-content"></div>
  </div>
</div>

<img id="img-full" alt="">

<script>window.__CLIENT = @json($client);</script>
<script src="/liturgia/js/ws.js?v={{ filemtime(public_path('liturgia/js/ws.js')) }}"></script>
<script src="/liturgia/js/notangka.js?v={{ filemtime(public_path('liturgia/js/notangka.js')) }}"></script>
<script src="/liturgia/js/output.js?v={{ filemtime(public_path('liturgia/js/output.js')) }}"></script>
<script>LiturgiaOutput.init({ page: 'lower', client: window.__CLIENT });</script>
</body>
</html>
