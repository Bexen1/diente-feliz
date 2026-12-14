@php
    $usuario = auth()->user();
    $seguimiento = $paciente->seguimiento;
    $esResponsable = $seguimiento?->responsable_id === $usuario->id;
    $ocupado = $seguimiento?->responsable?->activo && ! $esResponsable;
    $acciones = [];
    if ($seguimiento?->contactado_en) {
        if ($usuario->esAdministrador() || $seguimiento->contactado_por === $usuario->id) {
            $acciones['reabrir'] = 'Reabrir';
        }
    } elseif ($esResponsable) {
        $acciones = ['contactar' => 'Registrar contacto', 'liberar' => 'Liberar'];
    } elseif (! $ocupado) {
        $acciones = ['tomar' => 'Tomar seguimiento', 'contactar' => 'Registrar contacto'];
    } elseif ($usuario->esAdministrador()) {
        $acciones['liberar'] = 'Liberar';
    }
@endphp

<div class="small mb-2">
    @if ($seguimiento?->contactado_en)
        <span class="badge text-bg-success">Contactado</span>
        {{ $seguimiento->contacto?->nombre }} · {{ $seguimiento->contactado_en->format('d/m/Y H:i') }}
    @elseif ($ocupado || $esResponsable)
        <span class="badge text-bg-primary">Asignado</span>
        {{ $seguimiento->responsable?->nombre }}
    @else
        <span class="text-body-secondary">Sin asignar</span>
    @endif
</div>
<div class="d-flex gap-1 flex-wrap">
    <a class="btn btn-sm btn-outline-primary" href="{{ route('pacientes.show', $paciente) }}">Ver paciente</a>
    @if (! $ocupado || $usuario->esAdministrador())
        <a class="btn btn-sm btn-outline-primary" href="{{ route('citas.index', ['rut' => $paciente->rut]) }}#form-cita">Agendar cita</a>
    @endif
    @if ($acciones)
        <form method="POST" action="{{ route('seguimiento.update', $paciente) }}" class="d-flex gap-1 flex-wrap">
            @csrf
            @foreach ($acciones as $accion => $etiqueta)
                <button type="submit" name="accion" value="{{ $accion }}" class="btn btn-sm {{ in_array($accion, ['contactar', 'tomar'], true) ? 'btn-primary' : 'btn-outline-secondary' }}">
                    {{ $etiqueta }}
                </button>
            @endforeach
        </form>
    @endif
</div>
