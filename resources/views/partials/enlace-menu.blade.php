@if (Route::has($ruta))
    @php($activa = request()->routeIs(Str::before($ruta, '.').'*'))
    <a href="{{ route($ruta) }}" @class(['activo' => $activa]) @if ($activa) aria-current="page" @endif>
        <i class="bi {{ $icono }}" aria-hidden="true"></i><span>{{ $texto }}</span>
    </a>
@endif
