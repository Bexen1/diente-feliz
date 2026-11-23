<!doctype html>
<html lang="es">
<head>
    @include('partials.head')
    <meta name="robots" content="noindex, nofollow">
    <title>Confirmar cita · Diente Feliz</title>
</head>
<body class="min-vh-100 d-flex align-items-center">
<main class="container py-3" style="max-width: 32rem;">
    <div class="panel text-center">
        <h1 class="h4">{{ $cita->estado === 'confirmada' ? 'Cita confirmada' : 'Confirmar asistencia' }}</h1>
        <p>Clínica Dental Diente Feliz · {{ $cita->box->sucursal->nombre }}</p>
        <p class="fw-bold mono">{{ $cita->hora_inicio->format('d/m/Y H:i') }}</p>
        @if ($cita->estado !== 'confirmada')
            <form method="POST" action="{{ route('citas.publica.confirmar', $token) }}">
                @csrf
                <button class="btn btn-primary" type="submit">Confirmar mi asistencia</button>
            </form>
        @endif
    </div>
</main>
</body>
</html>
