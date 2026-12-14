<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Cita;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavegacionCitaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_agenda_diaria_y_semanal_enlazan_al_detalle_autorizado(): void
    {
        $cita = Cita::findOrFail(1);
        $ruta = route('citas.show', $cita);
        $this->actingAs($cita->doctor->usuario);

        foreach (['dia', 'semana'] as $vista) {
            $this->get(route('citas.index', ['fecha' => $cita->hora_inicio->toDateString(), 'vista' => $vista]))
                ->assertOk()->assertSee($ruta)
                ->assertSee($vista === 'dia' ? 'class="agenda-cita"' : 'class="semana-cita"', false)
                ->assertSee('class="cita-tarjeta-superior"', false);
        }

        $this->get($ruta)->assertOk()->assertSee('Confirmar')->assertSee('Reagendar');
        $this->get(route('citas.show', 2))->assertForbidden();
    }

    public function test_enlace_directo_pide_autenticacion_y_se_recupera_tras_ingresar(): void
    {
        $ruta = route('citas.show', 1);
        $this->get($ruta)->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'camila@dientefeliz.test', 'password' => 'DienteFeliz2026'])
            ->assertRedirect($ruta);
        $this->get($ruta)->assertOk();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->get($ruta)->assertRedirect(route('login'));
    }

    public function test_conserva_los_filtros_de_agenda_al_abrir_y_confirmar_una_cita(): void
    {
        $cita = Cita::findOrFail(1);
        $contexto = [
            'fecha' => $cita->hora_inicio->toDateString(),
            'doctor_id' => $cita->doctor_id,
            'box_id' => $cita->box_id,
            'sucursal_id' => $cita->box->sucursal_id,
            'vista' => 'semana',
        ];
        $parametros = ['cita' => $cita, 'agenda' => $contexto];
        $agenda = route('citas.index', $contexto);
        $detalle = route('citas.show', $parametros);

        $this->actingAs($cita->doctor->usuario)->get($agenda)
            ->assertOk()->assertSee('Ir a un día de la semana')->assertSee($detalle);
        $this->get($detalle)->assertOk()->assertSee($agenda)->assertSee(route('citas.edit', $parametros));
        $this->get(route('citas.edit', $parametros))->assertOk()->assertSee($agenda);
        $this->get(route('citas.cancelar', $parametros))->assertOk()->assertSee($agenda);
        $this->patch(route('citas.estado', $parametros), ['estado' => 'confirmada'])->assertRedirect($agenda);

        $this->get(route('citas.show', ['cita' => $cita, 'agenda' => 'https://example.com']))
            ->assertOk()->assertSee(route('citas.index', ['fecha' => $contexto['fecha']]));
    }

    public function test_historial_abre_la_cita_y_limita_los_datos_clinicos(): void
    {
        $cita = Cita::findOrFail(1);
        $otraCita = Cita::findOrFail(2);
        $dentista = $cita->doctor->usuario;
        $paciente = $cita->paciente;
        $panel = route('citas.show', ['cita' => $cita, 'panel' => 1]);

        $evolucion = $paciente->ficha->evoluciones()->create([
            'doctor_id' => $cita->doctor_id,
            'fecha' => $cita->hora_inicio->toDateString(),
            'diagnostico' => 'Control periodontal de ejemplo',
            'tratamiento_realizado' => 'Destartraje de ejemplo',
        ]);
        $paciente->ficha->evoluciones()->create([
            'doctor_id' => $otraCita->doctor_id,
            'fecha' => $cita->hora_inicio->toDateString(),
            'diagnostico' => 'Nota de otro dentista',
        ]);

        $this->actingAs($dentista)->get(route('pacientes.show', $paciente))
            ->assertOk()->assertSee('id="panel-cita"', false)->assertSee(route('citas.show', $cita));
        $this->get($panel)->assertOk()->assertSee('data-detalle-fragmento')
            ->assertSee('Duración')->assertDontSee('Control periodontal de ejemplo');
        $this->get(route('citas.show', ['cita' => $otraCita, 'panel' => 1]))->assertForbidden();

        $cita->update(['estado' => 'atendida']);
        $this->get($panel)->assertOk()
            ->assertSee('Control periodontal de ejemplo')->assertSee('Destartraje de ejemplo')
            ->assertSee(route('atenciones.show', $evolucion))->assertDontSee('Nota de otro dentista');

        $recepcionista = Usuario::where('email', 'valentina@dientefeliz.test')->sole();
        $this->actingAs($recepcionista)->get($panel)->assertOk()
            ->assertSee('Atendida')->assertDontSee('Control periodontal de ejemplo');

        $cita->replicate()->fill([
            'hora_inicio' => $cita->hora_inicio->copy()->setTime(15, 0),
            'hora_fin' => $cita->hora_inicio->copy()->setTime(15, 45),
        ])->save();
        $this->actingAs($dentista)->get($panel)->assertOk()
            ->assertSee('Hay varias citas atendidas')->assertDontSee('Control periodontal de ejemplo');
    }

    public function test_notificaciones_por_cita_y_lecturas_independientes_por_usuario(): void
    {
        $admin = Usuario::where('email', 'admin@dientefeliz.test')->firstOrFail();
        $cita = Cita::findOrFail(1);
        $otra = Cita::findOrFail(2);
        $this->actingAs($admin)->patch(route('citas.estado', $cita), ['estado' => 'confirmada'])
            ->assertRedirect(route('citas.index', ['fecha' => $cita->hora_inicio->toDateString()]));
        $this->patch(route('citas.estado', $otra), ['estado' => 'cancelada', 'motivo' => 'Cambio de disponibilidad'])
            ->assertRedirect();

        $evento = AuditoriaLog::where('tabla_afectada', 'citas')->where('registro_id', $cita->id)->sole();
        $eventoAjeno = AuditoriaLog::where('tabla_afectada', 'citas')->where('registro_id', $otra->id)->sole();
        $evento->created_at = now()->subDay();
        $evento->save();
        $abrir = route('notificaciones.abrir', $evento);

        $this->actingAs($cita->doctor->usuario)->get('/notificaciones')
            ->assertOk()->assertSee('Ayer')->assertSee('Cita confirmada')->assertSee('class="notificacion-estado-nuevo"', false)
            ->assertDontSee('Cita cancelada');
        $this->post(route('notificaciones.abrir', $eventoAjeno))->assertNotFound();
        $this->post($abrir)->assertRedirect(route('citas.show', $cita));
        $this->post($abrir)->assertRedirect(route('citas.show', $cita));
        $this->assertDatabaseCount('notificaciones_leidas', 1);
        $this->get('/notificaciones')->assertSee('Leída')->assertDontSee('class="notificacion-estado-nuevo"', false);
        $this->get('/notificaciones?filtro=no-leidas')
            ->assertOk()->assertSee('No hay notificaciones sin leer.')->assertDontSee('Cita confirmada');

        $this->actingAs($admin)->get('/notificaciones?filtro=no-leidas')
            ->assertSeeInOrder(['Hoy', 'Cita cancelada', 'Ayer', 'Cita confirmada'])->assertDontSee('Leída');

        $cambio = [
            'doctor_id' => $cita->doctor_id, 'box_id' => $cita->box_id,
            'fecha' => $cita->hora_inicio->toDateString(), 'hora' => '15:00', 'duracion' => 45,
        ];
        $this->put(route('citas.update', $cita), $cambio)->assertSessionHasNoErrors()->assertRedirect();
        $this->put(route('citas.update', $cita), $cambio)->assertSessionHasNoErrors()->assertRedirect();
        $notificaciones = $this->get('/notificaciones')->assertOk()->assertSeeInOrder(['Horario anterior', '09:00', 'Horario nuevo', '15:00']);
        $this->assertSame(1, substr_count($notificaciones->getContent(), '<strong>Cita reagendada</strong>'));
    }

    public function test_filtra_el_historial_de_citas_sin_ocultar_la_proxima_cita(): void
    {
        $proxima = Cita::findOrFail(1);
        $dia = $proxima->hora_inicio->copy()->addYears(2);
        $anterior = $proxima->replicate()->fill([
            'estado' => 'atendida',
            'hora_inicio' => $dia,
            'hora_fin' => $dia->copy()->addMinutes(30),
        ]);
        $anterior->save();
        $fecha = $dia->toDateString();

        $this->actingAs($proxima->doctor->usuario)->get(route('pacientes.show', [
            'paciente' => $proxima->paciente,
            'estado' => 'atendida',
            'desde' => $fecha,
            'hasta' => $fecha,
        ]))->assertOk()->assertViewHas('proximaCita', fn (Cita $cita) => $cita->is($proxima))
            ->assertViewHas('historial', fn ($historial) => $historial->pluck('id')->all() === [$anterior->id])
            ->assertSee(route('citas.show', $anterior));
    }

    public function test_marca_notificaciones_de_todas_las_paginas_solo_para_el_usuario_actual(): void
    {
        $admin = Usuario::where('email', 'admin@dientefeliz.test')->sole();
        $cita = Cita::findOrFail(1);
        $ajena = Cita::findOrFail(2);
        $this->actingAs($admin)->patch(route('citas.estado', $cita), ['estado' => 'confirmada'])->assertRedirect();
        $this->patch(route('citas.estado', $ajena), ['estado' => 'cancelada', 'motivo' => 'Cambio de disponibilidad'])->assertRedirect();
        $evento = AuditoriaLog::where('tabla_afectada', 'citas')->where('registro_id', $cita->id)->sole();
        $eventoAjeno = AuditoriaLog::where('tabla_afectada', 'citas')->where('registro_id', $ajena->id)->sole();
        for ($i = 0; $i < 20; $i++) {
            $evento->replicate()->save();
        }

        $this->get(route('notificaciones.index', ['tipo' => 'cancelar']))
            ->assertOk()->assertSee('Cita cancelada')->assertDontSee('Cita confirmada');

        $dentista = $cita->doctor->usuario;
        $filtros = ['filtro' => 'no-leidas', 'tipo' => 'cambiar_estado'];
        $ruta = route('notificaciones.index', $filtros);
        $marcar = route('notificaciones.marcar-leidas', $filtros);
        $this->actingAs($dentista)->get($ruta)->assertOk()->assertSee('Marcar todas como leídas');
        $this->post($marcar)->assertRedirect($ruta);
        $this->post($marcar)->assertRedirect($ruta);
        $this->assertDatabaseCount('notificaciones_leidas', 21);
        $this->assertDatabaseMissing('notificaciones_leidas', ['auditoria_log_id' => $eventoAjeno->id]);
        $this->get($ruta)->assertOk()->assertSee('No hay notificaciones sin leer de este tipo.');
        $this->actingAs($admin)->get($ruta)->assertOk()->assertSee('Cita confirmada');
    }
}
