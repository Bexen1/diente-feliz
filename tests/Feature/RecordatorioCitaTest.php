<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\Usuario;
use App\Services\CitaService;
use App\Services\RecordatorioCitaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecordatorioCitaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_correo_envia_un_enlace_opaco_y_el_paciente_confirma_una_vez(): void
    {
        config(['recordatorios.correo_activo' => true]);
        $cita = Cita::findOrFail(1);
        $cita->paciente->update(['email' => 'paciente@example.test', 'canal_recordatorios' => 'correo']);
        $texto = '';
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $mensaje) use (&$texto) {
            $texto = $mensaje;

            return true;
        });
        $recepcionista = Usuario::where('email', 'valentina@dientefeliz.test')->sole();
        $rutaEnvio = route('citas.recordatorio.enviar', $cita);
        $this->actingAs($recepcionista)->post($rutaEnvio)->assertSessionHas('exito');
        $this->post($rutaEnvio)->assertSessionHas('error');
        $this->assertStringNotContainsString($cita->paciente->rut, $texto);
        preg_match('~/confirmar-cita/([a-zA-Z0-9]{64})~', $texto, $coincidencia);
        $token = $coincidencia[1];
        $registro = $cita->recordatorios()->sole();
        $this->assertSame(hash('sha256', $token), $registro->token_hash);

        $this->post('/logout');
        $url = route('citas.publica.show', $token);
        $this->get($url)->assertOk()->assertDontSee($cita->paciente->nombre);
        $this->assertSame('agendada', $cita->fresh()->estado);
        $this->post($url)->assertRedirect($url);
        $this->assertSame('confirmada', $cita->fresh()->estado);
        $this->assertNotNull($registro->fresh()->confirmado_en);

        app(CitaService::class)->reagendar($cita, [
            'fecha' => $cita->hora_inicio->toDateString(), 'hora' => '15:00', 'duracion' => 45,
            'doctor_id' => $cita->doctor_id, 'box_id' => $cita->box_id,
        ]);
        $this->get($url)->assertNotFound();
    }

    public function test_whatsapp_envia_plantilla_y_acepta_estados_firmados(): void
    {
        config(['recordatorios.whatsapp' => [
            'activo' => true, 'version' => 'v26.0', 'telefono_id' => '123', 'token' => 'credencial-de-prueba',
            'plantilla' => 'recordatorio', 'idioma' => 'es', 'secreto_app' => 'secreto-de-prueba',
        ]]);
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.prueba']]])]);
        $cita = Cita::findOrFail(1);
        $cita->paciente->update(['canal_recordatorios' => 'whatsapp', 'telefono' => '+56912345678']);
        $registro = app(RecordatorioCitaService::class)->enviar($cita);
        $this->assertSame('enviado', $registro->estado);
        Http::assertSent(fn ($request) => $request['to'] === '56912345678'
            && $request['template']['name'] === 'recordatorio'
            && strlen($request['template']['components'][1]['parameters'][0]['text']) === 64);

        $body = json_encode(['entry' => [['changes' => [['value' => [
            'statuses' => [['id' => 'wamid.prueba', 'status' => 'delivered']],
        ]]]]]]);
        $ruta = '/webhooks/whatsapp';
        $this->call('POST', $ruta, server: ['CONTENT_TYPE' => 'application/json'], content: $body)->assertForbidden();
        $this->call('POST', $ruta, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secreto-de-prueba'),
        ], content: $body)->assertNoContent();
        $this->assertSame('entregado', $registro->fresh()->estado);
    }
}
