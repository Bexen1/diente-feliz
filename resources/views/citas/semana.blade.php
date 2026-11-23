@php
    $porDia = $citas->groupBy(fn ($c) => $c->hora_inicio->toDateString());
@endphp
<div class="panel tabla-contenedor">
    <div class="semana">
        @for ($i = 0; $i < 5; $i++)
            @php
                $dia = $desde->copy()->addDays($i);
                $delDia = $porDia->get($dia->toDateString(), collect());
                $vigentes = $delDia->whereNotIn('estado', \App\Models\Cita::ESTADOS_LIBERAN_HORARIO)->count();
                $bloqueosDia = $bloqueos->filter(fn ($bloqueo) => $dia->betweenIncluded($bloqueo->fecha_inicio, $bloqueo->fecha_fin));
            @endphp
            <div @class(['semana-dia', 'semana-hoy' => $dia->isToday()])>
                <a href="{{ route('citas.index', ['fecha' => $dia->toDateString(), 'vista' => 'dia'] + $filtros) }}" class="semana-encabezado">
                    <span>{{ ucfirst($dia->locale('es')->isoFormat('ddd D')) }} @if ($dia->isToday()) <span class="semana-marca-hoy">Hoy</span> @endif</span>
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
                    <a href="{{ route('citas.show', $cita) }}" @class(['semana-cita', 'semana-cita-libre' => in_array($cita->estado, \App\Models\Cita::ESTADOS_LIBERAN_HORARIO)])
                         style="border-left-color: {{ $colorDoctor[$cita->doctor_id] ?? '#888' }};">
                        @include('citas.tarjeta-contenido')
                    </a>
                @empty
                    <p class="small text-body-secondary mb-0 px-1">Sin citas</p>
                @endforelse
            </div>
        @endfor
    </div>
</div>
