<?php

namespace App\Services;

use App\Models\Paciente;
use Illuminate\Support\Collection;

class ExportacionFichaService
{
    public const SECCIONES = [
        'antecedentes' => 'Antecedentes de salud',
        'odontograma' => 'Odontograma',
        'plan-tratamiento' => 'Plan de tratamiento',
        'historial-odontograma' => 'Historial del odontograma',
        'atenciones' => 'Historial de atenciones',
        'radiografias' => 'Radiografías',
        'observaciones' => 'Observaciones generales',
    ];

    public function seccion(Paciente $paciente, string $seccion, ?int $pieza): array
    {
        $ficha = $paciente->ficha()->firstOrFail();
        $odontograma = $ficha->estado_odontograma_json ?? [];

        [$columnas, $filas] = match ($seccion) {
            'antecedentes' => [[], [
                ['Alergias', $paciente->alergias ?: 'Sin registro'],
                ['Patologías base', $paciente->patologias ?: 'Sin registro'],
                ['Medicamentos', $paciente->medicamentos ?: 'Sin registro'],
            ]],
            'odontograma' => [['Pieza', 'Estado', 'Caras', 'Fecha'], collect($odontograma)->sortKeys()
                ->map(fn ($hallazgo, $numero) => [
                    $numero, OdontogramaService::ESTADOS[$hallazgo['estado']][1] ?? $hallazgo['estado'],
                    implode(', ', $hallazgo['caras'] ?? []) ?: '—', $hallazgo['fecha'] ?? '—',
                ])],
            'plan-tratamiento' => [['Presupuesto', 'Tratamiento', 'Realizados', 'Pendientes'], $this->filasDelPlan($paciente)],
            'historial-odontograma' => [['Fecha', 'Pieza', 'Antes', 'Después', 'Caras', 'Registrado por'],
                app(OdontogramaService::class)->historial($ficha, $pieza)->map(fn ($cambio) => [
                    $cambio['fecha']->format('d/m/Y H:i'), $cambio['pieza'], $cambio['antes'],
                    $cambio['despues'], implode(', ', $cambio['caras']) ?: '—', $cambio['usuario'],
                ])],
            'atenciones' => [['Fecha', 'Doctor', 'Diagnóstico', 'Tratamiento'],
                $ficha->evoluciones()->with('doctor.usuario')->orderByDesc('fecha')->orderByDesc('id')->get()
                    ->map(fn ($evolucion) => [
                        $evolucion->fecha->format('d/m/Y'), $evolucion->doctor->nombre,
                        $evolucion->diagnostico, $evolucion->tratamiento_realizado ?: 'Sin registro',
                    ])],
            'observaciones' => [[], []],
            'radiografias' => [[], []],
        };

        return [
            'paciente' => $paciente,
            'seccion' => $seccion,
            'titulo' => self::SECCIONES[$seccion],
            'columnas' => $columnas,
            'filas' => $filas,
            'odontograma' => $seccion === 'odontograma' ? $odontograma : [],
            'pieza' => $seccion === 'historial-odontograma' ? $pieza : null,
            'observaciones' => $seccion === 'observaciones' ? $ficha->evolucion_general : null,
            'radiografias' => $seccion === 'radiografias' ? $ficha->radiografias()->orderByDesc('fecha')->get() : [],
        ];
    }

    private function filasDelPlan(Paciente $paciente): Collection
    {
        return app(PlanTratamientoService::class)->planDelPaciente($paciente)
            ->flatMap(fn ($item) => $item['presupuesto']->detalles->map(fn ($detalle) => [
                'N.° '.$item['presupuesto']->id,
                $detalle->tratamiento->nombre,
                $detalle->cantidad_realizada.' / '.$detalle->cantidad,
                $detalle->pendientes(),
            ]));
    }

    public function datos(Paciente $paciente): array
    {
        $paciente->load([
            'convenio',
            'ficha.evoluciones' => fn ($q) => $q->with('doctor.usuario')->orderBy('fecha')->orderBy('id'),
            'ficha.radiografias' => fn ($q) => $q->orderBy('fecha'),
            'citas' => fn ($q) => $q->with(['doctor.usuario', 'box.sucursal'])->orderBy('hora_inicio'),
            'presupuestos' => fn ($q) => $q->with(['doctor.usuario', 'detalles.tratamiento', 'pagos'])->orderBy('created_at'),
        ]);

        $ficha = $paciente->ficha;

        return [
            'generado' => now()->format('Y-m-d H:i:s'),
            'clinica' => 'Clínica Dental Diente Feliz',
            'paciente' => [
                'rut' => $paciente->rut,
                'nombre' => $paciente->nombre,
                'fecha_nacimiento' => $paciente->fecha_nacimiento?->format('Y-m-d'),
                'telefono' => $paciente->telefono,
                'email' => $paciente->email,
                'direccion' => $paciente->direccion,
                'contacto_emergencia' => [
                    'nombre' => $paciente->contacto_emergencia_nombre,
                    'telefono' => $paciente->contacto_emergencia_telefono,
                ],
                'convenio' => $paciente->convenio?->institucion,
                'activo' => $paciente->activo,
            ],
            'antecedentes_salud' => [
                'alergias' => $paciente->alergias,
                'patologias' => $paciente->patologias,
                'medicamentos' => $paciente->medicamentos,
            ],
            'ficha' => [
                'observaciones_generales' => $ficha?->evolucion_general,
                'odontograma' => $ficha?->estado_odontograma_json ?: (object) [],
            ],
            'atenciones' => ($ficha?->evoluciones ?? collect())->map(fn ($e) => [
                'fecha' => $e->fecha->format('Y-m-d'),
                'doctor' => $e->doctor->nombre,
                'diagnostico' => $e->diagnostico,
                'tratamiento_realizado' => $e->tratamiento_realizado,
            ])->values()->all(),
            'radiografias' => ($ficha?->radiografias ?? collect())->map(fn ($r) => [
                'fecha' => $r->fecha->format('Y-m-d'),
                'diagnostico' => $r->diagnostico,
                'archivo' => basename($r->ruta_archivo),
            ])->values()->all(),
            'citas' => $paciente->citas->map(fn ($c) => [
                'inicio' => $c->hora_inicio->format('Y-m-d H:i'),
                'fin' => $c->hora_fin->format('Y-m-d H:i'),
                'doctor' => $c->doctor->nombre,
                'box' => $c->box->nombre,
                'sucursal' => $c->box->sucursal->nombre,
                'estado' => $c->estado,
            ])->values()->all(),
            'presupuestos' => $paciente->presupuestos->map(fn ($p) => [
                'numero' => $p->id,
                'fecha' => $p->created_at->format('Y-m-d'),
                'doctor' => $p->doctor->nombre,
                'estado' => $p->estado,
                'total' => (float) $p->total_calculado,
                'tratamientos' => $p->detalles->map(fn ($d) => [
                    'tratamiento' => $d->tratamiento->nombre,
                    'cantidad' => $d->cantidad,
                    'realizados' => $d->cantidad_realizada,
                    'subtotal' => (float) $d->subtotal,
                ])->values()->all(),
                'pagos' => $p->pagos->map(fn ($pago) => [
                    'fecha' => $pago->fecha->format('Y-m-d'),
                    'monto' => (float) $pago->monto,
                    'metodo' => $pago->nombre_metodo,
                    'estado' => $pago->estado,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
