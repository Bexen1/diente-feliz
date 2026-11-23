<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\RecordatorioCita;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RecordatorioCitaService
{
    public const PENDIENTES = ['agendada', 'reagendada'];

    public function enviar(Cita $cita, bool $reintentar = false): ?RecordatorioCita
    {
        $token = Str::random(64);
        $reserva = DB::transaction(function () use ($cita, $token, $reintentar) {
            $cita = Cita::with('paciente')->lockForUpdate()->findOrFail($cita->id);
            $canal = $cita->paciente->canal_recordatorios;
            $destino = $this->destino($cita);
            if (! $destino || ! $this->canalActivo($canal) || ! $cita->hora_inicio->isFuture()
                || ! in_array($cita->estado, self::PENDIENTES, true)) {
                return null;
            }

            $registro = $cita->recordatorios()->firstOrNew([
                'canal' => $canal, 'version' => $cita->version_recordatorio,
            ]);
            if ($registro->exists && (! $reintentar || $registro->estado !== 'fallido')) {
                return null;
            }

            $registro->fill([
                'estado' => 'enviando',
                'token_hash' => hash('sha256', $token),
                'contacto_hash' => $this->hashContacto($destino),
                'referencia' => null,
                'enviado_en' => null,
            ])->save();

            return [$registro, $destino, $cita];
        });

        if ($reserva === null) {
            return null;
        }

        [$registro, $destino, $cita] = $reserva;

        try {
            $referencia = $this->despachar($cita, $registro->canal, $destino, $token);
            $registro->update(['estado' => 'enviado', 'enviado_en' => now(), 'referencia' => $referencia]);
        } catch (Throwable $e) {
            // Un fallo de conexión puede ocurrir tras la aceptación por el proveedor.
            // No se vuelve a enviar automáticamente con una respuesta incierta.
            $registro->update(['estado' => $e instanceof RuntimeException && $e->getCode() === 422 ? 'fallido' : 'incierto']);
        }

        return $registro;
    }

    public function canalActivo(?string $canal): bool
    {
        return match ($canal) {
            'correo' => config('recordatorios.correo_activo')
                && (app()->environment('testing') || ! in_array(config('mail.default'), ['log', 'array'], true)),
            'whatsapp' => config('recordatorios.whatsapp.activo')
                && preg_match('/^v\d+\.\d+$/', (string) config('recordatorios.whatsapp.version'))
                && ctype_digit((string) config('recordatorios.whatsapp.telefono_id'))
                && filled(config('recordatorios.whatsapp.token')) && filled(config('recordatorios.whatsapp.plantilla')),
            default => false,
        };
    }

    public function vigente(RecordatorioCita $registro, Cita $cita): bool
    {
        $destino = $this->destino($cita);

        return $registro->estado !== 'fallido'
            && $destino !== null && $registro->canal === $cita->paciente->canal_recordatorios
            && hash_equals($registro->contacto_hash, $this->hashContacto($destino))
            && $cita->version_recordatorio === $registro->version
            && $cita->hora_inicio->isFuture() && in_array($cita->estado, Cita::ESTADOS_VIGENTES, true);
    }

    private function destino(Cita $cita): ?string
    {
        $paciente = $cita->paciente;

        return match ($paciente->canal_recordatorios) {
            'correo' => filter_var($paciente->email, FILTER_VALIDATE_EMAIL) ?: null,
            'whatsapp' => preg_match('/^\+[1-9]\d{7,14}$/', $telefono = preg_replace('/[ ()-]/', '', $paciente->telefono))
                ? substr($telefono, 1) : null,
            default => null,
        };
    }

    private function hashContacto(string $destino): string
    {
        return hash_hmac('sha256', $destino, config('app.key'));
    }

    private function despachar(Cita $cita, string $canal, string $destino, string $token): ?string
    {
        $fecha = $cita->hora_inicio->format('d/m/Y');
        $hora = $cita->hora_inicio->format('H:i');
        $sucursal = $cita->box->sucursal->nombre;
        if ($canal === 'correo') {
            $url = rtrim(config('app.url'), '/').route('citas.publica.show', ['token' => $token], absolute: false);
            $texto = "Tienes una cita en Clínica Dental Diente Feliz el {$fecha} a las {$hora} en {$sucursal}.\n\nConfirma tu asistencia en {$url}";
            if (! Mail::raw($texto, fn ($correo) => $correo->to($destino)->subject('Confirma tu cita en Diente Feliz'))) {
                throw new RuntimeException('El mensaje no se envió.', 422);
            }

            return null;
        }

        $config = config('recordatorios.whatsapp');
        $respuesta = Http::withToken($config['token'])->timeout(15)
            ->post("https://graph.facebook.com/{$config['version']}/{$config['telefono_id']}/messages", [
                'messaging_product' => 'whatsapp', 'to' => $destino, 'type' => 'template',
                'template' => [
                    'name' => $config['plantilla'],
                    'language' => ['code' => $config['idioma']],
                    'components' => [
                        ['type' => 'body', 'parameters' => array_map(
                            fn ($texto) => ['type' => 'text', 'text' => $texto], [$fecha, $hora, $sucursal],
                        )],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0',
                            'parameters' => [['type' => 'text', 'text' => $token]]],
                    ],
                ],
            ]);

        $referencia = $respuesta->json('messages.0.id');
        if (! $respuesta->successful() || ! is_string($referencia)) {
            throw new RuntimeException('El proveedor no confirmó la recepción de la solicitud.', $respuesta->clientError() ? 422 : 0);
        }

        return $referencia;
    }
}
