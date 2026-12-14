<div data-detalle-fragmento>
    <header class="cita-resumen">
        <div class="cita-resumen-fecha mono">{{ $cita->hora_inicio->format('d/m/Y H:i') }}–{{ $cita->hora_fin->format('H:i') }}</div>
        @include('partials.estado-cita', ['estado' => $cita->estado])
        <div class="cita-resumen-dentista"><i class="bi bi-person-badge" aria-hidden="true"></i> {{ $cita->doctor->nombre }}</div>
    </header>
    <dl class="row mb-3">
        <dt class="col-sm-4">Paciente</dt>
        <dd class="col-sm-8"><a href="{{ route('pacientes.show', $cita->paciente) }}">{{ $cita->paciente->nombre }}</a> · {{ $cita->paciente->rut }}</dd>
        <dt class="col-sm-4">Duración</dt>
        <dd class="col-sm-8">{{ $cita->duracion }} minutos</dd>
        <dt class="col-sm-4">Box</dt>
        <dd class="col-sm-8">{{ $cita->box->nombre }} · {{ $cita->box->sucursal->nombre }}</dd>
    </dl>

    @if ($atencionesDelDia !== null)
        <h2 class="h6"><i class="bi bi-journal-medical"></i> Registro clínico</h2>
        @if ($variasCitasAtendidas)
            <p class="mb-2">Hay varias citas atendidas con este dentista el mismo día. Los registros se pueden consultar en el
                <a href="{{ route('fichas.show', $cita->paciente) }}#historial-ficha">historial de ficha</a>.</p>
        @elseif ($atencionesDelDia->isEmpty())
            <p class="text-body-secondary mb-2">No hay registros clínicos de este dentista para esa fecha.</p>
        @else
            <p class="small text-body-secondary mb-2">{{ $cita->atencion ? 'Atención vinculada a esta cita.' : 'Registros del mismo día sin vínculo directo con la cita.' }}</p>
            @foreach ($atencionesDelDia as $atencion)
                <div class="border-top pt-2 mb-2">
                    <div class="text-pre-line"><strong>Diagnóstico</strong> {{ $atencion->diagnostico }}</div>
                    <div class="text-pre-line"><strong>Tratamiento realizado</strong> {{ $atencion->tratamiento_realizado ?: 'Sin registro' }}</div>
                    <a href="{{ route('atenciones.show', ['evolucion' => $atencion, 'agenda' => $contextoAgenda]) }}" class="btn btn-sm btn-outline-primary mt-2">Ver atención</a>
                </div>
            @endforeach
        @endif
    @endif

    @can('registrarAtencion', $cita)
        @if ($cita->hora_inicio->lte(now()) && ! in_array($cita->estado, \App\Models\Cita::ESTADOS_LIBERAN_HORARIO, true) && ! $cita->atencion)
            <a href="{{ route('citas.atencion.create', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" class="btn btn-primary mb-2">Registrar atención</a>
        @endif
    @endcan

    @unless ($enPanel)
        @can('modificar', $cita)
            @if ($cita->paciente->canal_recordatorios || $recordatorio)
                <div class="border rounded p-2 mb-3">
                    <strong>Recordatorio al paciente</strong>
                    <span class="text-body-secondary">· {{ $cita->paciente->canal_recordatorios === 'correo' ? 'Correo' : 'WhatsApp' }}</span>
                    <div class="small mt-1">
                        {{ match ($recordatorio?->estado) {
                            'enviado' => 'Aceptado por el proveedor',
                            'entregado' => 'Entregado',
                            'leido' => 'Leído en WhatsApp',
                            'fallido' => 'Envío rechazado',
                            'incierto' => 'Envío sin verificación',
                            'enviando' => 'En proceso de envío',
                            default => $puedeEnviar ? 'Pendiente de envío' : 'Sin envío registrado',
                        } }}
                        @if ($recordatorio?->confirmado_en)
                            · Confirmado por el paciente el {{ $recordatorio->confirmado_en->format('d/m/Y H:i') }}
                        @endif
                    </div>
                    @if ($puedeEnviar)
                        <form method="POST" action="{{ route('citas.recordatorio.enviar', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" class="mt-2">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-primary">{{ $recordatorio ? 'Reintentar envío' : 'Enviar recordatorio' }}</button>
                        </form>
                    @endif
                </div>
            @endif
        @endcan
        <div class="d-flex flex-wrap gap-2">
            @include('citas.acciones')
        </div>
    @endunless
</div>
