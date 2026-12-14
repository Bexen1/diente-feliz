<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgendaFiltroRequest;
use App\Models\Cita;
use App\Models\RecordatorioCita;
use App\Services\CitaService;
use App\Services\RecordatorioCitaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RecordatorioCitaController extends Controller
{
    public function enviar(Request $request, Cita $cita, RecordatorioCitaService $recordatorios)
    {
        Gate::authorize('modificar', $cita);
        $registro = $recordatorios->enviar($cita, reintentar: true);

        return redirect()->route('citas.show', ['cita' => $cita, 'agenda' => AgendaFiltroRequest::contextoPara($request)])->with(
            $registro?->estado === 'enviado' ? 'exito' : 'error',
            match ($registro?->estado) {
                'enviado' => 'El proveedor aceptó el recordatorio.',
                'fallido' => 'El proveedor rechazó el recordatorio. Puedes reintentar.',
                'incierto' => 'El proveedor no confirmó el envío. Revisa el contacto antes de repetirlo por otra vía.',
                default => 'La cita no está pendiente, el canal no está disponible o el recordatorio ya se procesó.',
            },
        );
    }

    public function show(string $token, RecordatorioCitaService $recordatorios)
    {
        $registro = $this->buscar($token);
        $cita = $registro->cita()->with('paciente', 'box.sucursal')->firstOrFail();
        abort_unless($recordatorios->vigente($registro, $cita), 404);

        return response()->view('citas.confirmacion-publica', compact('cita', 'token'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function confirmar(string $token, RecordatorioCitaService $recordatorios, CitaService $agenda)
    {
        $registro = $this->buscar($token);
        DB::transaction(function () use ($registro, $token, $recordatorios, $agenda) {
            $cita = Cita::with('paciente')->lockForUpdate()->findOrFail($registro->cita_id);
            $registro->refresh();
            abort_unless(hash_equals($registro->token_hash, hash('sha256', $token)) && $recordatorios->vigente($registro, $cita), 404);

            if ($cita->estado !== 'confirmada') {
                $agenda->cambiarEstado($cita, 'confirmada');
            }
            if ($registro->confirmado_en === null) {
                $registro->update(['confirmado_en' => now()]);
            }
        });

        return redirect()->route('citas.publica.show', ['token' => $token]);
    }

    private function buscar(string $token): RecordatorioCita
    {
        return RecordatorioCita::where('token_hash', hash('sha256', $token))->firstOrFail();
    }

    public function verificarWhatsApp(Request $request)
    {
        $token = (string) config('recordatorios.whatsapp.verificar_token');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function recibirWhatsApp(Request $request)
    {
        $secreto = (string) config('recordatorios.whatsapp.secreto_app');
        abort_unless($secreto !== '' && hash_equals(
            'sha256='.hash_hmac('sha256', $request->getContent(), $secreto),
            (string) $request->header('X-Hub-Signature-256'),
        ), 403);

        foreach (data_get($request->json()->all(), 'entry.*.changes.*.value.statuses.*', []) as $evento) {
            $estado = match ($evento['status'] ?? null) {
                'delivered' => 'entregado',
                'read' => 'leido',
                'failed' => 'fallido',
                default => null,
            };
            if ($estado && is_string($evento['id'] ?? null)) {
                RecordatorioCita::where('canal', 'whatsapp')->where('referencia', $evento['id'])
                    ->whereIn('estado', $estado === 'leido' ? ['enviado', 'entregado'] : ['enviado'])
                    ->update(['estado' => $estado]);
            }
        }

        return response()->noContent();
    }
}
