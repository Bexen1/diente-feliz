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
        $abrir = route('notificaciones.abrir', $evento);

        $this->actingAs($cita->doctor->usuario)->get('/notificaciones')
            ->assertOk()->assertSee('Cita confirmada')->assertSee('Pendiente')->assertDontSee('Cita cancelada');
        $this->post(route('notificaciones.abrir', $eventoAjeno))->assertNotFound();
        $this->post($abrir)->assertRedirect(route('citas.show', $cita));
        $this->post($abrir)->assertRedirect(route('citas.show', $cita));
        $this->assertDatabaseCount('notificaciones_leidas', 1);
        $this->get('/notificaciones')->assertSee('Leída')->assertDontSee('Pendiente');

        $this->actingAs($admin)->get('/notificaciones')
            ->assertSee('Cita confirmada')->assertSee('Cita cancelada')->assertDontSee('Leída');

        $cambio = [
            'doctor_id' => $cita->doctor_id, 'box_id' => $cita->box_id,
            'fecha' => $cita->hora_inicio->toDateString(), 'hora' => '15:00', 'duracion' => 45,
        ];
        $this->put(route('citas.update', $cita), $cambio)->assertSessionHasNoErrors()->assertRedirect();
        $this->put(route('citas.update', $cita), $cambio)->assertSessionHasNoErrors()->assertRedirect();
        $notificaciones = $this->get('/notificaciones')->assertOk();
        $this->assertSame(1, substr_count($notificaciones->getContent(), '<strong>Cita reagendada</strong>'));
    }
}
