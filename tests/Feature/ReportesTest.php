<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Cita;
use App\Models\DetallePresupuesto;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Presupuesto;
use App\Models\Tratamiento;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function administrador(): Usuario
    {
        return Usuario::where('email', 'admin@dientefeliz.test')->sole();
    }

    public function test_reporte_de_citas_conserva_filtros_en_pantalla_y_exportaciones(): void
    {
        $cita = Cita::findOrFail(1);
        $otra = Cita::findOrFail(2);
        $dia = $cita->hora_inicio->toDateString();
        $filtros = [
            'tipo' => 'citas', 'desde' => $dia, 'hasta' => $dia,
            'sucursal_id' => $cita->box->sucursal_id, 'doctor_id' => $cita->doctor_id,
            'box_id' => $cita->box_id, 'estado_cita' => $cita->estado,
        ];

        $this->actingAs($this->administrador());
        $pantalla = $this->get(route('reportes.index', $filtros))->assertOk()
            ->assertViewHas('reporte', fn (array $reporte) => $reporte['resumen']['Citas'] === count($reporte['filas'])
                && in_array($cita->paciente->nombre, array_column($reporte['filas'], 1), true)
                && ! in_array($otra->paciente->nombre, array_column($reporte['filas'], 1), true))
            ->assertSee('Sucursal')->assertSee('Profesional');

        foreach (['csv', 'pdf', 'imprimir'] as $formato) {
            $pantalla->assertSee(route('reportes.index', [
                'tipo' => 'citas', 'desde' => $dia, 'hasta' => $dia, 'estado_cita' => $cita->estado,
                'sucursal_id' => $cita->box->sucursal_id, 'doctor_id' => $cita->doctor_id,
                'box_id' => $cita->box_id, 'formato' => $formato,
            ]));
        }
        $csv = $this->get(route('reportes.index', $filtros + ['formato' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString($cita->paciente->nombre, $csv);
        $this->assertStringNotContainsString($otra->paciente->nombre, $csv);
        $this->assertStringContainsString('Resumen;Valor', $csv);

        $pdf = $this->get(route('reportes.index', $filtros + ['formato' => 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $auditoria = AuditoriaLog::where('accion', 'exportar_reporte')->latest('id')->firstOrFail();
        $this->assertEquals($cita->box_id, data_get($auditoria->payload_cambios_json, 'despues.box_id'));

        $this->get(route('reportes.index', $filtros + ['formato' => 'imprimir']))->assertOk()
            ->assertSee($cita->paciente->nombre)
            ->assertDontSee($otra->paciente->nombre);
    }

    public function test_saldos_agrupa_antiguedad_y_descuenta_solo_abonos_vigentes(): void
    {
        $presupuesto = Presupuesto::findOrFail(1)->replicate()->fill(['estado' => 'aceptado', 'total_calculado' => 100000]);
        $presupuesto->created_at = today()->subDays(45);
        $presupuesto->save();
        $presupuesto->pagos()->createMany([
            ['fecha' => today(), 'monto' => 20000, 'estado' => 'vigente', 'metodo' => 'debito'],
            ['fecha' => today(), 'monto' => 15000, 'estado' => 'anulado', 'metodo' => 'efectivo'],
        ]);
        $emision = $presupuesto->created_at->toDateString();

        $this->actingAs($this->administrador())->get(route('reportes.index', [
            'tipo' => 'saldos', 'desde' => $emision, 'hasta' => $emision, 'antiguedad' => '31-60',
        ]))->assertOk()->assertSee(route('presupuestos.show', $presupuesto))
            ->assertViewHas('reporte', fn (array $reporte) => collect($reporte['filas'])
                ->contains(fn (array $fila) => $fila[1] === $presupuesto->id && $fila[4] === '31 a 60 días'
                    && $fila[6] === 20000.0 && $fila[7] === 80000.0));

        $this->get(route('reportes.index', [
            'tipo' => 'saldos', 'desde' => $emision, 'hasta' => $emision, 'antiguedad' => 'hasta-30',
        ]))->assertOk()->assertDontSee(route('presupuestos.show', $presupuesto));
    }

    public function test_seguimiento_distingue_sesiones_pendientes_y_proxima_cita(): void
    {
        $conCita = Cita::findOrFail(1);
        $sinCita = Cita::findOrFail(2);
        $sinCita->paciente->citas()->where('hora_inicio', '>=', now())->update(['estado' => 'cancelada']);
        $emision = today()->subYears(3)->startOfMonth();
        $tratamiento = Tratamiento::firstOrFail();
        $base = Presupuesto::findOrFail(1);
        foreach ([$conCita, $sinCita] as $cita) {
            $presupuesto = $base->replicate()->fill([
                'paciente_id' => $cita->paciente_id, 'doctor_id' => $cita->doctor_id, 'estado' => 'aceptado',
            ]);
            $presupuesto->created_at = $emision;
            $presupuesto->save();
            $presupuesto->detalles()->save(new DetallePresupuesto([
                'tratamiento_id' => $tratamiento->id, 'cantidad' => 3, 'cantidad_realizada' => 1, 'subtotal' => 45000,
            ]));
        }
        $filtros = ['tipo' => 'tratamientos', 'desde' => $emision->toDateString(), 'hasta' => $emision->toDateString()];
        $this->actingAs($this->administrador())->get(route('reportes.index', $filtros))
            ->assertOk()->assertViewHas('reporte', fn (array $reporte) => $reporte['resumen']['Sesiones pendientes'] === 4
                && count($reporte['filas']) === 2 && $reporte['filas'][0][7] !== 'Sin próxima cita');

        $this->get(route('reportes.index', $filtros + ['sin_proxima_cita' => 1]))->assertOk()
            ->assertViewHas('reporte', fn (array $reporte) => count($reporte['filas']) === 1
                && $reporte['filas'][0][0] === $sinCita->paciente->nombre && $reporte['filas'][0][6] === 2
                && $reporte['resumen']['Pacientes con pendientes sin cita'] === 1);
        $this->get(route('reportes.index', ['tipo' => 'tratamientos']))->assertOk()
            ->assertViewHas('desde', fn ($desde) => $desde->isSameDay($emision));
    }

    public function test_cierre_de_caja_separa_pagos_anulados_y_total_vigente(): void
    {
        $dia = today()->subYears(3)->toDateString();
        foreach ([['debito', 'vigente', 24000], ['debito', 'anulado', 10000], ['efectivo', 'vigente', 6000]] as [$metodo, $estado, $monto]) {
            Pago::create(['presupuesto_id' => 1, 'fecha' => $dia, 'monto' => $monto, 'estado' => $estado, 'metodo' => $metodo]);
        }
        $this->actingAs($this->administrador())->get(route('reportes.index', ['tipo' => 'caja', 'desde' => $dia, 'hasta' => $dia]))
            ->assertOk()->assertViewHas('reporte', fn (array $reporte) => $reporte['resumen']['Total de caja'] === 30000.0
                && $reporte['resumen']['Monto anulado'] === 10000.0
                && in_array([Pago::METODOS['debito'], 1, 24000.0, 1, 10000.0], $reporte['filas'], true));
    }

    public function test_comparacion_usa_el_tramo_inmediatamente_anterior_de_igual_duracion(): void
    {
        $desde = today()->subYears(3)->startOfMonth()->addDays(10);
        $hasta = $desde->copy()->addDay();
        $base = Cita::findOrFail(1);
        foreach ([
            [$desde->copy()->subDays(2), 'atendida'],
            [$desde->copy()->subDay(), 'no_asistio'],
            [$desde, 'atendida'],
            [$hasta, 'atendida'],
            [$desde->copy()->subDays(3), 'atendida'],
        ] as [$dia, $estado]) {
            $base->replicate()->fill([
                'hora_inicio' => $dia->copy()->setTime(10, 0), 'hora_fin' => $dia->copy()->setTime(11, 0), 'estado' => $estado,
            ])->save();
        }

        $this->actingAs($this->administrador())->get(route('reportes.index', [
            'tipo' => 'comparacion', 'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(),
        ]))->assertOk()->assertViewHas('reporte', fn (array $reporte) => $reporte['filas'][0] === ['Citas atendidas', 2, 1, 1.0]
            && $reporte['filas'][1] === ['Inasistencias', 0, 1, -1.0]
            && $reporte['filas'][2] === ['Horas ocupadas', 2.0, 1.0, 1.0]);
    }

    public function test_reporte_de_tratamientos_mantiene_el_permiso_de_ficha_clinica(): void
    {
        $recepcionista = Usuario::where('email', 'valentina@dientefeliz.test')->sole();
        $recepcionista->rol->permisos()->attach(Permiso::where('clave', 'reportes.ver')->value('id'));

        $this->actingAs($recepcionista)->get(route('reportes.index', ['tipo' => 'caja']))->assertOk();
        $this->get(route('reportes.index', ['tipo' => 'tratamientos', 'formato' => 'csv']))->assertForbidden();
    }
}
