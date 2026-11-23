@foreach ($enlaces as [$ruta, $texto, $icono])
    @include('partials.enlace-menu', compact('ruta', 'texto', 'icono'))
@endforeach

@if ($menuAdmin !== [])
    <div class="menu-titulo">Administración</div>
    @foreach ($menuAdmin as [$ruta, $texto, $icono])
        @include('partials.enlace-menu', compact('ruta', 'texto', 'icono'))
    @endforeach
@endif
