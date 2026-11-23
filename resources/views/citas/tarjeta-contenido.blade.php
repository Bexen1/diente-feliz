<div class="cita-tarjeta-superior">
    <time class="cita-hora mono" datetime="{{ $cita->hora_inicio->toIso8601String() }}">{{ $cita->hora_inicio->format('H:i') }}</time>
    @include('partials.estado-cita', ['estado' => $cita->estado])
</div>
<div class="cita-paciente">{{ $cita->paciente->nombre }}</div>
<div class="cita-contexto">{{ $cita->doctor->nombre }}@if ($vista === 'semana') · {{ $cita->box->nombre }}@endif</div>
