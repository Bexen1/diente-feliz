@extends('layouts.app')

@section('titulo', 'Cupo liberado')

@section('contenido')
    <div class="titulo-pagina">
        <div>
            <h1>Cupo liberado</h1>
            <p class="text-body-secondary mb-0">
                {{ $cupo->inicio->format('d/m/Y H:i') }} a {{ $cupo->fin->format('H:i') }}
                · {{ $cupo->doctor->nombre }} · {{ $cupo->box->sucursal->nombre }} · {{ $cupo->box->nombre }}
            </p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('citas.index', $contextoAgenda + ['fecha' => $cupo->inicio->toDateString()]) }}">Volver a la Agenda</a>
    </div>
    @php($accion = route('cupos-liberados.update', ['cupo' => $cupo, 'agenda' => $contextoAgenda]))

    @if ($problema)
        <div class="alert alert-warning" role="status">{{ $problema }}</div>
    @endif
    @foreach (['accion', 'solicitud_id', 'lista_espera', 'hora', 'doctor_id', 'box_id'] as $campo)
        @error($campo) <div class="alert alert-warning" role="alert">{{ $message }}</div> @enderror
    @endforeach

    @if ($cupo->solicitudOfrecida)
        <div class="panel d-flex flex-wrap gap-2 justify-content-between align-items-center my-3">
            <div>
                <strong>Oferta registrada para {{ $cupo->solicitudOfrecida->paciente->nombre }}</strong>
                <p class="small text-body-secondary mb-0">{{ $cupo->ofrecidaPor?->nombre }} · {{ $cupo->ofrecida_en?->format('d/m/Y H:i') }}</p>
            </div>
            <form method="POST" action="{{ $accion }}">
                @csrf
                <input type="hidden" name="solicitud_id" value="{{ $cupo->solicitud_ofrecida_id }}">
                <button class="btn btn-sm btn-outline-secondary" type="submit" name="accion" value="liberar">Liberar oferta</button>
            </form>
        </div>
    @endif

    @unless ($problema)
        <section class="panel">
            <h2>Pacientes compatibles</h2>
            <p class="small text-body-secondary">En orden de inscripción. Registra la oferta y reserva cuando el paciente confirme.</p>
            @forelse ($solicitudes as $solicitud)
                <div @class(['py-2 d-flex flex-wrap gap-2 justify-content-between align-items-center', 'border-bottom' => ! $loop->last])>
                    <div>
                        <a class="fw-semibold" href="{{ route('pacientes.show', $solicitud->paciente) }}">{{ $solicitud->paciente->nombre }}</a>
                        <div class="text-body-secondary small">
                            {{ $solicitud->paciente->telefono }} · Inscripción {{ $solicitud->created_at->format('d/m/Y') }}
                        </div>
                        @if ($solicitud->citaAAdelantar)
                            <div class="text-body-secondary small">Adelanta la cita del {{ $solicitud->citaAAdelantar->hora_inicio->format('d/m/Y H:i') }} · {{ $solicitud->citaAAdelantar->duracion }} min</div>
                        @endif
                    </div>
                    @if ($cupo->solicitudOfrecida?->estado !== 'pendiente' || $cupo->solicitud_ofrecida_id === $solicitud->id)
                        <form method="POST" action="{{ $accion }}" class="d-flex flex-wrap gap-2">
                            @csrf
                            <input type="hidden" name="solicitud_id" value="{{ $solicitud->id }}">
                            @if ($cupo->solicitud_ofrecida_id !== $solicitud->id)
                                <button class="btn btn-sm btn-outline-primary" type="submit" name="accion" value="ofrecer">Registrar oferta</button>
                            @endif
                            <button class="btn btn-sm btn-primary" type="submit" name="accion" value="reservar">
                                {{ $solicitud->cita_a_adelantar_id ? 'Confirmar adelanto' : 'Reservar cupo' }}
                            </button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-body-secondary mb-0">No hay pacientes con disponibilidad compatible para este cupo.</p>
            @endforelse
        </section>
    @endunless
@endsection
