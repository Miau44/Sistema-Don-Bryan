<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @include('cash-sessions._pdf-styles')
    </style>
</head>
<body>
    <img class="watermark watermark-symbol" src="{{ public_path('images/pdf-watermarks/simbolo_verde_marca_de_agua.png') }}" alt="">
    <img class="watermark watermark-pot" src="{{ public_path('images/pdf-watermarks/olla_de_monedas_marca_de_agua.png') }}" alt="">
    @include('cash-sessions._pdf-content')
</body>
</html>
