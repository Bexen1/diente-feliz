<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Bloqueo;
use App\Models\Cita;
use App\Models\CupoLiberado;
use App\Models\Paciente;
use App\Models\SolicitudListaEspera;
use App\Models\Sucursal;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListaEsperaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function recepcion(): Usuario
    {
        return Usuario::where('email', 'valentina@dientefeliz.test')->sole();
    }

    private function cancelarCita(): CupoLiberado
    {
        $this->actingAs($this->recepcion())->patch(route('citas.estado', 1), [
            'estado' => 'cancelada', 'motivo' => 'El paciente canceló',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return CupoLiberado::where('cita_origen_id', 1)->sole();
    }

    private function inscribir(int $paciente, array $preferencias = []): SolicitudListaEspera
    {
        $this->post(route('lista-espera.store'), ['paciente_id' => $paciente] + $preferencias)
            ->assertSessionHasNoErrors()->assertRedirect(route('lista-espera.index'));

        return SolicitudListaEspera::where('paciente_id', $paciente)->where('estado', 'pendiente')->sole();
    }

    public function test_cupo_cancelado_muestra_solo_pacientes_compatibles_en_orden_de_inscripcion(): void
    {
        $this->freezeTime();
        $cupo = $this->cancelarCita();
        $primera = $this->inscribir(4, [
            'doctor_id' => $cupo->doctor_id, 'sucursal_id' => $cupo->box->sucursal_id,
            'dias' => [$cupo->inicio->dayOfWeekIso], 'desde' => '09:00', 'hasta' => '09:45',
        ]);
        $segunda = $this->inscribir(3);
        $this->inscribir(2); // Jorge tiene otra cita que se cruza con el cupo.
        $this->inscribir(1, ['desde' => '09:00', 'hasta' => '09:30']);

        $contexto = ['fecha' => $cupo->inicio->toDateString(), 'vista' => 'semana'];
        $this->get(route('citas.index', $contexto))->assertOk()
            ->assertSee(route('cupos-liberados.show', ['cupo' => $cupo, 'agenda' => $contexto]))
            ->assertSee('Cupos liberados (1)');
        $this->get(route('cupos-liberados.show', $cupo))->assertOk()
            ->assertViewHas('solicitudes', fn ($solicitudes) => $solicitudes->modelKeys() === [$primera->id, $segunda->id]);
    }

    public function test_oferta_exclusiva_y_reserva_exacta_admiten_un_reintento_sin_duplicados(): void
    {
        $cupo = $this->cancelarCita();
        $primera = $this->inscribir(4);
        $segunda = $this->inscribir(3);
        $ruta = route('cupos-liberados.update', $cupo);
        $volver = route('cupos-liberados.show', $cupo);

        $this->from($volver)->post($ruta, ['accion' => 'ofrecer', 'solicitud_id' => $primera->id])
            ->assertSessionHasNoErrors()->assertRedirect($volver);
        $this->post($ruta, ['accion' => 'ofrecer', 'solicitud_id' => $primera->id])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditoriaLog::where('accion', 'ofrecer_cupo')->count());
        $this->post($ruta, ['accion' => 'reservar', 'solicitud_id' => $segunda->id])->assertSessionHasErrors('lista_espera');
        $this->post($ruta, ['accion' => 'liberar', 'solicitud_id' => $segunda->id])->assertSessionHasErrors('lista_espera');
        $this->post($ruta, ['accion' => 'liberar', 'solicitud_id' => $primera->id])->assertSessionHasNoErrors();
        $this->post($ruta, ['accion' => 'reservar', 'solicitud_id' => $segunda->id])->assertSessionHasNoErrors();

        $segunda->refresh();
        $cita = $segunda->cita;
        $this->assertSame('reservada', $segunda->estado);
        $this->assertSame($segunda->paciente_id, $cita->paciente_id);
        $this->assertSame($cupo->doctor_id, $cita->doctor_id);
        $this->assertSame($cupo->box_id, $cita->box_id);
        $this->assertTrue($cupo->inicio->eq($cita->hora_inicio));
        $this->assertTrue($cupo->fin->eq($cita->hora_fin));
        $this->post($ruta, ['accion' => 'reservar', 'solicitud_id' => $segunda->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('citas.show', $cita));
        $this->assertSame(1, AuditoriaLog::where('accion', 'reservar_cupo')->count());
        $this->get(route('citas.index', ['fecha' => $cupo->inicio->toDateString()]))
            ->assertOk()->assertViewHas('cuposLiberados', fn ($cupos) => $cupos->isEmpty());
    }

    public function test_el_cupo_se_revalida_si_aparece_un_bloqueo_o_una_reserva_de_agenda(): void
    {
        $cupo = $this->cancelarCita();
        $solicitud = $this->inscribir(4);
        $ruta = route('cupos-liberados.update', $cupo);
        $datos = ['accion' => 'reservar', 'solicitud_id' => $solicitud->id];
        $dia = $cupo->inicio->toDateString();
        $bloqueo = Bloqueo::create([
            'box_id' => $cupo->box_id, 'fecha_inicio' => $dia, 'fecha_fin' => $dia, 'motivo' => 'Mantención',
        ]);
        $this->post($ruta, $datos)->assertSessionHasErrors('hora');
        $this->assertSame('pendiente', $solicitud->fresh()->estado);
        $this->assertNull($solicitud->fresh()->cita_id);
        $bloqueo->delete();

        $this->post(route('citas.store'), [
            'rut' => Paciente::findOrFail(3)->rut, 'fecha' => $dia, 'hora' => '09:00',
            'doctor_id' => $cupo->doctor_id, 'box_id' => $cupo->box_id, 'duracion' => 45,
        ])->assertSessionHasNoErrors();

        $this->post($ruta, $datos)->assertSessionHasErrors('hora');
        $this->assertNull($solicitud->fresh()->cita_id);
        $this->assertSame(0, AuditoriaLog::where('accion', 'reservar_cupo')->count());
    }

    public function test_reagendar_libera_el_horario_anterior_solo_si_el_cambio_se_guarda(): void
    {
        $cita = Cita::findOrFail(1);
        $original = [
            'doctor_id' => $cita->doctor_id, 'box_id' => $cita->box_id,
            'fecha' => $cita->hora_inicio->toDateString(), 'hora' => '09:00', 'duracion' => 45,
        ];
        $ruta = route('citas.update', $cita);

        $this->actingAs($this->recepcion())->put($ruta, $original)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cupos_liberados', 0);
        $this->put($ruta, array_replace($original, ['hora' => '09:45']))->assertSessionHasErrors('hora');
        $this->assertDatabaseCount('cupos_liberados', 0);

        $this->put($ruta, array_replace($original, ['hora' => '15:00']))->assertSessionHasNoErrors();
        $cupo = CupoLiberado::sole();
        $this->assertTrue($cupo->inicio->eq($cita->hora_inicio));
        $this->assertTrue($cupo->fin->eq($cita->hora_fin));
        $this->assertSame('15:00', $cita->fresh()->hora_inicio->format('H:i'));
    }

    public function test_validacion_y_permisos_de_la_lista_de_espera(): void
    {
        $cupo = $this->cancelarCita();
        $solicitud = $this->inscribir(4);
        $this->post(route('lista-espera.store'), ['paciente_id' => 4])->assertSessionHasErrors('paciente_id');
        $this->put(route('lista-espera.update', $solicitud), ['desde' => '15:00', 'hasta' => '09:00'])
            ->assertSessionHasErrors('hasta');
        $this->put(route('lista-espera.update', $solicitud), ['dias' => [1, 4], 'desde' => '08:00', 'hasta' => '11:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame([1, 4], $solicitud->fresh()->dias);
        $this->delete(route('lista-espera.destroy', $solicitud))->assertSessionHasNoErrors();
        $this->assertSame('retirada', $solicitud->fresh()->estado);
        $this->inscribir(4);

        $recepcion = $this->recepcion();
        $recepcion->update(['sucursal_clinica_id' => Sucursal::create(['nombre' => 'Otra sucursal', 'direccion' => 'Dirección de prueba'])->id]);
        $this->actingAs($recepcion)->get(route('cupos-liberados.show', $cupo))->assertNotFound();
        $dentista = Usuario::where('email', 'camila@dientefeliz.test')->sole();
        $this->actingAs($dentista)->get(route('lista-espera.index'))->assertForbidden();
        $this->get(route('cupos-liberados.show', $cupo))->assertForbidden();
    }

    public function test_acortar_cita_libera_solo_el_tramo_que_queda_disponible(): void
    {
        $cita = Cita::findOrFail(4);
        $this->actingAs($this->recepcion())->put(route('citas.update', $cita), [
            'doctor_id' => $cita->doctor_id, 'box_id' => $cita->box_id,
            'fecha' => $cita->hora_inicio->toDateString(), 'hora' => '11:00', 'duracion' => 30,
        ])->assertSessionHasNoErrors();

        $cupo = CupoLiberado::sole();
        $this->assertSame('11:30', $cupo->inicio->format('H:i'));
        $this->assertSame('12:00', $cupo->fin->format('H:i'));
        $this->get(route('citas.index', ['fecha' => $cupo->inicio->toDateString()]))
            ->assertViewHas('cuposLiberados', fn ($cupos) => $cupos->contains($cupo));
    }

    public function test_adelanta_la_misma_cita_y_libera_la_anterior_al_confirmar(): void
    {
        $original = Cita::findOrFail(4);
        $tarde = $original->hora_inicio->copy()->addWeek();
        $original->update(['hora_inicio' => $tarde, 'hora_fin' => $tarde->copy()->addMinutes(30)]);
        $cupo = $this->cancelarCita();
        $this->get(route('citas.show', $original))->assertOk()->assertSee('Buscar cupo anterior');
        $this->get(route('lista-espera.create', ['cita_a_adelantar_id' => $original->id]))
            ->assertOk()->assertSee($tarde->format('d/m/Y H:i'));

        $this->post(route('lista-espera.store'), [
            'paciente_id' => $original->paciente_id, 'cita_a_adelantar_id' => $original->id,
            'fecha_preferida' => $tarde->toDateString(),
        ])->assertSessionHasErrors('fecha_preferida');
        $solicitud = $this->inscribir($original->paciente_id, [
            'cita_a_adelantar_id' => $original->id, 'fecha_preferida' => $cupo->inicio->toDateString(),
            'desde' => '09:00', 'hasta' => '09:30',
        ]);
        $ruta = route('cupos-liberados.update', $cupo);
        $this->get(route('cupos-liberados.show', $cupo))->assertOk()->assertSee('Confirmar adelanto');
        $this->post($ruta, ['accion' => 'ofrecer', 'solicitud_id' => $solicitud->id])->assertSessionHasNoErrors();
        $this->assertTrue($original->fresh()->hora_inicio->eq($tarde));
        $this->assertDatabaseCount('cupos_liberados', 1);

        $datos = ['accion' => 'reservar', 'solicitud_id' => $solicitud->id];
        $this->post($ruta, $datos)->assertSessionHasNoErrors()->assertRedirect(route('citas.show', $original));
        $this->post($ruta, $datos)->assertSessionHasNoErrors()->assertRedirect(route('citas.show', $original));

        $this->assertSame('reagendada', $original->fresh()->estado);
        $this->assertTrue($original->fresh()->hora_inicio->eq($cupo->inicio));
        $this->assertSame(30, $original->fresh()->duracion);
        $this->assertSame('reservada', $solicitud->fresh()->estado);
        $this->assertDatabaseCount('citas', 4);
        $liberado = CupoLiberado::where('cita_origen_id', $original->id)->sole();
        $this->assertTrue($liberado->inicio->eq($tarde));
    }

    public function test_solicitud_de_adelanto_excluye_un_cupo_del_mismo_dia(): void
    {
        $cupo = $this->cancelarCita();
        $original = Cita::findOrFail(4);
        $original->update(['hora_fin' => $original->hora_inicio->copy()->addMinutes(30)]);
        $solicitud = $this->inscribir($original->paciente_id, ['cita_a_adelantar_id' => $original->id]);

        $this->get(route('cupos-liberados.show', $cupo))->assertOk()
            ->assertViewHas('solicitudes', fn ($solicitudes) => $solicitudes->isEmpty());
        $this->post(route('cupos-liberados.update', $cupo), ['accion' => 'reservar', 'solicitud_id' => $solicitud->id])
            ->assertSessionHasErrors('lista_espera');
        $this->assertTrue($original->fresh()->hora_inicio->eq($original->hora_inicio));
    }
}
