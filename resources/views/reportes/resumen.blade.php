@if (! empty($reporte['criterios']) || ! empty($reporte['nota']))
    <p class="small text-body-secondary tenue mb-2">
        @foreach ($reporte['criterios'] ?? [] as $etiqueta => $valor)
            <strong>{{ $etiqueta }}</strong> {{ $valor }}@if (! $loop->last) · @endif
        @endforeach
        @if (! empty($reporte['criterios']) && isset($reporte['nota']))<br>@endif
        {{ $reporte['nota'] ?? '' }}
    </p>
@endif

@if (! empty($reporte['resumen']))
    <dl class="reporte-resumen">
        @foreach ($reporte['resumen'] as $etiqueta => $valor)
            <div>
                <dt>{{ $etiqueta }}</dt>
                <dd class="mono mb-0">
                    @if (in_array($etiqueta, $reporte['moneda_resumen'] ?? [], true))
                        @pesos($valor)
                    @else
                        {{ $valor }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
