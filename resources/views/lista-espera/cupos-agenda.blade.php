@if ($cuposLiberados->isNotEmpty())
    <details class="panel mb-3" open>
        <summary class="fw-semibold"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Cupos liberados ({{ $cuposLiberados->count() }})</summary>
        @foreach ($cuposLiberados as $cupo)
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-top mt-2 pt-2">
                <span>
                    <strong class="mono">{{ $cupo->inicio->format('d/m H:i') }} – {{ $cupo->fin->format('H:i') }}</strong>
                    <span class="text-body-secondary small">· {{ $cupo->doctor->nombre }} · {{ $cupo->box->nombre }} · {{ $cupo->box->sucursal->nombre }}</span>
                </span>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('cupos-liberados.show', ['cupo' => $cupo, 'agenda' => $contextoAgenda]) }}">Ver coincidencias</a>
            </div>
        @endforeach
    </details>
@endif
