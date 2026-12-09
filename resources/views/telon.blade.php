<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="description" content="Telón: la historia que paga el público. Cada pago CoDi es un voto y la historia sigue por donde decida la sala.">
    <title>{{ $preview['title'] ?? 'Telón' }}</title>
    @isset($preview)
    {{-- Vista previa al compartir la liga (ADR 0020). --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Telón">
    <meta property="og:locale" content="es_MX">
    <meta property="og:title" content="{{ $preview['title'] }}">
    <meta property="og:description" content="{{ $preview['description'] }}">
    <meta property="og:url" content="{{ $preview['url'] }}">
    @if ($preview['image'])
    <meta property="og:image" content="{{ $preview['image'] }}">
    <meta property="og:image:alt" content="Ilustración de la función {{ $preview['title'] }}">
    <meta name="twitter:card" content="summary_large_image">
    @else
    <meta name="twitter:card" content="summary">
    @endif
    @endisset
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🎭</text></svg>">
    <script type="application/json" id="telon-boot">@json($boot)</script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/main.tsx'])
</head>
<body>
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    <div id="root"></div>
    <noscript>Telón necesita JavaScript para mostrar la función en vivo.</noscript>
</body>
</html>
