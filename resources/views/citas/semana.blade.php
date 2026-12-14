@php
    $porDia = $citas->groupBy(fn ($c) => $c->hora_inicio->toDateString());
    $dias = collect(range(0, 4))->map(fn ($i) => $desde->copy()->addDays($i));
@endphp
<nav class="semana-saltos mb-2" aria-label="Ir a un día de la semana">
    @foreach ($dias as $dia)
        <a href="#semana-{{ $dia->toDateString() }}" @class(['btn btn-sm', 'btn-primary' => $dia->isToday(), 'btn-outline-primary' => ! $dia->isToday()])
           @if ($dia->isToday()) aria-current="date" @endif>{{ ucfirst($dia->locale('es')->isoFormat('ddd D')) }}</a>
    @endforeach
</nav>
<div class="panel tabla-contenedor">
    <div class="semana">
        @foreach ($dias as $dia)
            @php
                $delDia = $porDia->get($dia->toDateString(), collect());
                $vigentes = $delDia->whereNotIn('estado', \App\Models\Cita::ESTADOS_LIBERAN_HORARIO)->count();
                $bloqueosDia = $bloqueos->filter(fn ($bloqueo) => $dia->betweenIncluded($bloqueo->fecha_inicio, $bloqueo->fecha_fin));
            @endphp
            <section id="semana-{{ $dia->toDateString() }}" aria-labelledby="semana-titulo-{{ $loop->index }}" tabindex="-1"
                     @class(['semana-dia', 'semana-hoy' => $dia->isToday()])>
                <a href="{{ route('citas.index', ['fecha' => $dia->toDateString(), 'vista' => 'dia'] + $filtros) }}" class="semana-encabezado">
                    <span id="semana-titulo-{{ $loop->index }}">{{ ucfirst($dia->locale('es')->isoFormat('dddd D')) }} @if ($dia->isToday()) <span class="semana-marca-hoy">Hoy</span> @endif</span>
                    <span class="badge bg-primary-subtle text-primary-emphasis">{{ $vigentes }}</span>
                </a>
                @foreach ($bloqueosDia as $bloqueo)
                    @php
                        $feriado = Str::startsWith($bloqueo->motivo, 'Feriado:');
                    @endphp
                    <div class="semana-aviso">
                        <strong>{{ $feriado ? 'Feriado' : 'Bloqueo' }}</strong>
                        <span>{{ $feriado ? trim(Str::after($bloqueo->motivo, 'Feriado:')) : $bloqueo->alcance.' · '.$bloqueo->motivo }}</span>
                    </div>
                @endforeach
                @forelse ($delDia as $cita)
                    <a href="{{ route('citas.show', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" @class(['semana-cita', 'semana-cita-libre' => in_array($cita->estado, \App\Models\Cita::ESTADOS_LIBERAN_HORARIO)])
                         style="border-left-color: {{ $colorDoctor[$cita->doctor_id] ?? '#888' }};">
                        @include('citas.tarjeta-contenido')
                    </a>
                @empty
                    <p class="small text-body-secondary mb-0 px-1">Sin citas</p>
                @endforelse
            </section>
        @endforeach
    </div>
</div>
