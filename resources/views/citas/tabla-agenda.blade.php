<div class="panel tabla-contenedor">
    <h2><i class="bi bi-list-check" aria-hidden="true"></i> {{ $tituloCitas }}</h2>
    <table class="table align-middle mb-0">
        <thead><tr><th>{{ $vista === 'semana' ? 'Fecha y hora' : 'Hora' }}</th><th>Paciente</th><th>RUT</th><th>Dentista</th><th>Box</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @forelse ($citas as $cita)
            <tr>
                <td class="mono text-nowrap">
                    @if ($vista === 'semana') {{ $cita->hora_inicio->format('d/m') }} @endif
                    {{ $cita->hora_inicio->format('H:i') }}–{{ $cita->hora_fin->format('H:i') }}
                </td>
                <td><a href="{{ route('pacientes.show', $cita->paciente) }}">{{ $cita->paciente->nombre }}</a></td>
                <td class="mono">{{ $cita->paciente->rut }}</td>
                <td>{{ $cita->doctor->nombre }}</td>
                <td>{{ $cita->box->nombre }}</td>
                <td>
                    @include('partials.estado-cita', ['estado' => $cita->estado])
                    @if (\App\Services\CitaService::pendienteDeCierre($cita))
                        <span class="badge bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-bottom"></i> Pendiente de cierre</span>
                    @endif
                </td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('citas.show', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i> Ver cita</a>
                    @include('citas.acciones')
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-body-secondary">{{ $buscar !== '' ? 'No hay citas que coincidan con la búsqueda en este período.' : 'No hay citas para este día.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
