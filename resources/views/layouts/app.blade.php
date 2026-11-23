<!doctype html>
@php
    $usuario = auth()->user();
    $tema = array_key_exists($usuario->tema, \App\Models\Usuario::TEMAS) ? $usuario->tema : 'auto';
    [$temaNombre, $temaIcono, $temaSiguiente] = \App\Models\Usuario::TEMAS[$tema];
@endphp
<html lang="es"@if ($tema !== 'auto') class="{{ $tema }}"@endif>
<head>
    @include('partials.head')
    <title>@yield('titulo') · Diente Feliz</title>
    @stack('estilos')
</head>
<body>
@php
    $esAdmin = $usuario->esAdministrador();
    $mantenedores = $usuario->puede('mantenedores.gestionar');
    $menu = array_filter([
        ['inicio', 'Inicio', 'bi-house-door', true],
        ['citas.index', 'Agenda', 'bi-calendar3', true],
        ['pacientes.index', 'Pacientes', 'bi-people', true],
        ['notificaciones.index', 'Notificaciones', 'bi-bell', true],
        ['presupuestos.index', 'Presupuestos y pagos', 'bi-receipt', $usuario->puede('presupuestos.ver', 'presupuestos.gestionar', 'pagos.registrar')],
        ['dashboard', 'Dashboard', 'bi-bar-chart-line', $usuario->puede('dashboard.ver')],
        ['reportes.index', 'Reportes', 'bi-file-earmark-bar-graph', $usuario->puede('reportes.ver')],
    ], fn ($opcion) => $opcion[3]);
    $menuAdmin = array_filter([
        ['usuarios.index', 'Usuarios', 'bi-person-gear', $esAdmin],
        ['roles.index', 'Roles y permisos', 'bi-shield-lock', $esAdmin],
        ['doctores.index', 'Doctores y horarios', 'bi-person-badge', $esAdmin],
        ['bloqueos.index', 'Bloqueos de agenda', 'bi-calendar-x', $mantenedores],
        ['sucursales.index', 'Sucursales', 'bi-building', $mantenedores],
        ['box.index', 'Box', 'bi-door-open', $mantenedores],
        ['convenios.index', 'Convenios', 'bi-patch-check', $mantenedores],
        ['tratamientos.index', 'Tratamientos', 'bi-clipboard2-pulse', $mantenedores],
        ['auditoria.index', 'Auditoría', 'bi-shield-check', $usuario->puede('auditoria.ver')],
    ], fn ($opcion) => $opcion[3]);
    $rutasRapidas = ['citas.index', 'pacientes.index', 'notificaciones.index'];
    $palabras = array_values(array_filter(explode(' ', $usuario->nombre), fn ($p) => ! str_ends_with($p, '.')));
    $iniciales = mb_strtoupper(mb_substr($palabras[0] ?? '', 0, 1).mb_substr($palabras[1] ?? '', 0, 1));
@endphp
<header class="barra-movil no-imprimir">
    <a href="{{ route('inicio') }}" class="marca">
        <span class="marca-logo">@include('partials.logo')</span>
        <span class="marca-nombre">Diente Feliz</span>
    </a>
    <details class="menu-movil">
        <summary class="btn btn-sm btn-outline-primary"><i class="bi bi-list" aria-hidden="true"></i> Menú</summary>
        <div class="menu-movil-panel">
            <nav class="menu" aria-label="Más opciones">
                @include('partials.menu', ['enlaces' => array_filter($menu, fn ($opcion) => ! in_array($opcion[0], $rutasRapidas, true))])
            </nav>
            @include('partials.menu-usuario')
        </div>
    </details>
    <nav class="menu menu-rapido" aria-label="Accesos rápidos">
        @foreach ($menu as [$ruta, $texto, $icono])
            @if (in_array($ruta, $rutasRapidas, true))
                @include('partials.enlace-menu', compact('ruta', 'texto', 'icono'))
            @endif
        @endforeach
    </nav>
</header>

<div class="d-md-flex min-vh-100">
    <aside class="barra-lateral no-imprimir">
        <a href="{{ route('inicio') }}" class="marca">
            <span class="marca-logo">@include('partials.logo')</span>
            <span>
                <span class="marca-nombre">Diente Feliz</span>
                <small>Clínica dental</small>
            </span>
        </a>

        <nav class="menu" aria-label="Menú principal">
            @include('partials.menu', ['enlaces' => $menu])
        </nav>

        @include('partials.menu-usuario')
    </aside>

    <main class="flex-grow-1 p-3 p-md-4 p-xl-5 contenido">
        @if (session('exito'))
            <div class="alert alert-success align-items-center" role="status">
                <i class="bi bi-check-circle-fill"></i><span class="flex-grow-1">{{ session('exito') }}</span>
                @if (session('comprobante') && Route::has('pagos.comprobante'))
                    <a href="{{ route('pagos.comprobante', session('comprobante')) }}" class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Imprimir comprobante</a>
                @endif
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle-fill"></i><span>{{ session('error') }}</span></div>
        @endif

        @yield('contenido')
    </main>
</div>
@stack('scripts')
</body>
</html>
