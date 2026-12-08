<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="description" content="Telón: la historia que paga el público. Cada pago CoDi es un voto y la historia sigue por donde decida la sala.">
    <title>Telón</title>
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
