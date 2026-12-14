@can('modificar', $cita)
    @if (\App\Services\CitaService::pendienteDeCierre($cita))
        @include('citas.boton-estado', ['estado' => 'no_asistio', 'texto' => 'No asistió', 'clase' => 'btn-outline-secondary', 'icono' => 'bi-person-x'])
    @endif
    @if (in_array($cita->estado, ['agendada', 'reagendada']))
        @include('citas.boton-estado', ['estado' => 'confirmada', 'texto' => 'Confirmar', 'clase' => 'btn-outline-primary', 'icono' => 'bi-telephone-check'])
    @endif
    @if (in_array($cita->estado, ['agendada', 'reagendada', 'confirmada']))
        @include('citas.boton-estado', ['estado' => 'atendida', 'texto' => 'Atendida', 'clase' => 'btn-outline-success', 'icono' => 'bi-check2-circle'])
        <a href="{{ route('citas.edit', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-repeat"></i> Reagendar</a>
        <a href="{{ route('citas.cancelar', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle"></i> Cancelar</a>
    @endif
@endcan
