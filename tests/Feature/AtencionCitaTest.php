<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\DetallePresupuesto;
use App\Models\Sucursal;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AtencionCitaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_cierra_cita_con_atencion_y_odontograma_vinculados(): void
    {
        $cita = Cita::findOrFail(1);
        $dentista = $cita->doctor->usuario;
        $this->travelTo($cita->hora_inicio->copy()->addMinutes(20));
        $this->actingAs($dentista)->get(route('citas.atencion.create', $cita))->assertOk();
        $datos = [
            'diagnostico' => 'Control vinculado', 'tratamiento_realizado' => 'Control y registro',
            'hallazgos' => [
                ['pieza' => 14, 'estado' => 'caries', 'caras' => ['mesial']],
                ['pieza' => 15, 'estado' => 'restauracion', 'caras' => ['oclusal']],
            ],
        ];
        $this->post(route('citas.atencion.store', $cita), $datos)->assertRedirect();

        $cita->refresh();
        $this->assertSame('atendida', $cita->estado);
        $this->assertSame($cita->paciente->ficha->id, $cita->atencion->ficha_id);
        $this->assertSame('caries', $cita->paciente->ficha->estado_odontograma_json[14]['estado']);
        $this->assertSame('restauracion', $cita->paciente->ficha->estado_odontograma_json[15]['estado']);
        $this->get(route('citas.show', [$cita, 'panel' => 1]))->assertSee('Atención vinculada a esta cita.');
        $this->get(route('atenciones.show', $cita->atencion))->assertSee('Caries')->assertSee('mesial')->assertSee('Restauración');
        $this->post(route('citas.atencion.store', $cita), $datos)->assertSessionHasErrors('diagnostico');
        $this->assertSame(1, $cita->atencion()->count());
    }

    public function test_vincula_un_registro_anterior_solo_si_el_dentista_lo_selecciona(): void
    {
        $cita = Cita::findOrFail(1);
        $this->travelTo($cita->hora_inicio->copy()->addMinutes(20));
        $this->actingAs($cita->doctor->usuario);
        $ficha = $cita->paciente->ficha;
        $registro = $ficha->evoluciones()->create([
            'doctor_id' => $cita->doctor_id, 'fecha' => $cita->hora_inicio->toDateString(),
            'diagnostico' => 'Atención existente',
        ]);
        $ajeno = Cita::findOrFail(2)->paciente->ficha->evoluciones()->create([
            'doctor_id' => $cita->doctor_id, 'fecha' => $cita->hora_inicio->toDateString(),
            'diagnostico' => 'Atención de otro paciente',
        ]);
        $this->get(route('citas.atencion.create', $cita))->assertOk()->assertSee('Atención existente')->assertDontSee('Atención de otro paciente');
        $this->post(route('citas.atencion.store', $cita), ['evolucion_id' => $ajeno->id])->assertSessionHasErrors('evolucion_id');
        $this->post(route('citas.atencion.store', $cita), ['evolucion_id' => $registro->id])
            ->assertRedirect(route('atenciones.show', $registro));
        $this->assertSame($registro->id, $cita->atencion()->sole()->id);
        $this->assertSame('atendida', $cita->fresh()->estado);
    }

    public function test_cerrar_atencion_avanza_el_plan_una_vez_y_rechaza_un_detalle_ajeno(): void
    {
        $cita = Cita::findOrFail(1);
        $detalle = DetallePresupuesto::where('presupuesto_id', 1)->where('cantidad', 2)->sole();
        $presupuesto = $detalle->presupuesto->replicate()->fill(['paciente_id' => Cita::findOrFail(2)->paciente_id]);
        $presupuesto->save();
        $ajeno = $detalle->replicate()->fill(['presupuesto_id' => $presupuesto->id]);
        $ajeno->save();
        $this->travelTo($cita->hora_inicio->copy()->addMinutes(20));
        $this->actingAs($cita->doctor->usuario)->get(route('citas.atencion.create', $cita))
            ->assertOk()->assertSee('Sesión del plan de tratamiento');

        $ruta = route('citas.atencion.store', $cita);
        $datos = ['diagnostico' => 'Sesión registrada desde la cita'];
        $this->post($ruta, $datos + ['detalle_presupuesto_id' => $ajeno->id])->assertSessionHasErrors('detalle_presupuesto_id');
        $this->assertNull($cita->atencion()->first());
        $this->assertSame(0, $detalle->fresh()->cantidad_realizada);

        $this->post($ruta, $datos + ['detalle_presupuesto_id' => $detalle->id])->assertRedirect();
        $this->assertSame('atendida', $cita->fresh()->estado);
        $this->assertSame($detalle->id, $cita->atencion()->sole()->detalle_presupuesto_id);
        $this->assertSame(1, $detalle->fresh()->cantidad_realizada);

        $this->post($ruta, $datos + ['detalle_presupuesto_id' => $detalle->id])->assertSessionHasErrors('diagnostico');
        $this->assertSame(1, $detalle->fresh()->cantidad_realizada);
        $this->assertSame(1, $detalle->sesiones()->count());
    }

    public function test_vincular_una_sesion_ya_registrada_no_avanza_el_plan_otra_vez(): void
    {
        $cita = Cita::findOrFail(1);
        $detalle = DetallePresupuesto::where('presupuesto_id', 1)->where('cantidad', 2)->sole();
        $this->travelTo($cita->hora_inicio->copy()->addMinutes(20));

        $this->actingAs($cita->doctor->usuario)->post(route('detalles.realizado', $detalle))->assertSessionHasNoErrors();
        $atencion = $detalle->sesiones()->sole();

        $this->post(route('citas.atencion.store', $cita), [
            'evolucion_id' => $atencion->id,
            'detalle_presupuesto_id' => $detalle->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('atenciones.show', $atencion));

        $this->assertSame('atendida', $cita->fresh()->estado);
        $this->assertSame($cita->id, $atencion->fresh()->cita_id);
        $this->assertSame(1, $detalle->fresh()->cantidad_realizada);
    }

    public function test_restringe_ficha_exportacion_y_registro_por_paciente_y_sucursal(): void
    {
        $cita = Cita::findOrFail(1);
        $dentista = $cita->doctor->usuario;
        $this->actingAs($dentista)->get('/pacientes/2/ficha')->assertForbidden();
        $this->get('/pacientes/2/ficha/exportar/pdf')->assertForbidden();
        $this->get('/pacientes/2')->assertOk()->assertSee('Información restringida');

        $sucursal = Sucursal::create(['nombre' => 'Otra sucursal', 'direccion' => 'Dirección de prueba']);
        $dentista->update(['sucursal_clinica_id' => $sucursal->id]);
        $this->get(route('fichas.show', $cita->paciente))->assertForbidden();
        $this->get(route('citas.atencion.create', $cita))->assertForbidden();
        $this->actingAs(Usuario::where('email', 'admin@dientefeliz.test')->sole())
            ->get(route('fichas.show', $cita->paciente))->assertOk();
    }
}
