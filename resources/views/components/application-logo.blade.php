{{-- Logo de la aplicación; el ?v= por filemtime evita que el navegador sirva la imagen vieja tras cambiar el archivo --}}
@php
    $logoPath = 'images/logo_web.png';
    $logoVersion = @filemtime(public_path($logoPath)) ?: time();
@endphp
<div {{ $attributes->merge(['class' => 'brand-logo']) }}>
    <img src="{{ asset($logoPath) }}?v={{ $logoVersion }}" alt="{{ config('app.name') }} Logo">
</div>
