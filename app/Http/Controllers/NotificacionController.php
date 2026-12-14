<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaLog;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class NotificacionController extends Controller
{
    private const TIPOS = [
        'cancelar' => 'Cancelaciones',
        'reagendar' => 'Reagendamientos',
        'cambiar_estado' => 'Confirmaciones',
    ];

    public function index(Request $request)
    {
        $usuario = $request->user();
        $filtros = $this->filtros($request);
        $soloNoLeidas = isset($filtros['filtro']);
        $tipo = $filtros['tipo'] ?? null;
        $buscar = $filtros['buscar'] ?? '';
        $tipos = self::TIPOS;
        $hayNoLeidas = $this->eventosSinLeer($usuario)->exists();
        $notificaciones = $this->eventos($usuario)
            ->leftJoin('notificaciones_leidas as lecturas', function (JoinClause $join) use ($usuario) {
                $join->on('lecturas.auditoria_log_id', '=', 'auditoria_logs.id')
                    ->where('lecturas.usuario_id', $usuario->id);
            })
            ->select('auditoria_logs.*', 'lecturas.leida_en')
            ->when($soloNoLeidas, fn (Builder $eventos) => $eventos->whereNull('lecturas.leida_en'))
            ->when($tipo, fn (Builder $eventos) => $eventos->where('auditoria_logs.accion', $tipo))
            ->when($buscar !== '', fn (Builder $eventos) => $eventos->whereHas('cita.paciente', fn ($p) => $p->coincideCon($buscar)))
            ->with('cita.paciente')
            ->orderByRaw('auditoria_logs.created_at DESC NULLS LAST')
            ->orderByDesc('auditoria_logs.id')
            ->simplePaginate(20)
            ->appends($filtros);
        $grupos = $notificaciones->getCollection()->groupBy(fn (AuditoriaLog $evento) => $evento->created_at?->toDateString() ?? '');

        return view('notificaciones.index', compact('notificaciones', 'grupos', 'soloNoLeidas', 'tipo', 'tipos', 'filtros', 'hayNoLeidas', 'buscar'));
    }

    public function marcarLeidas(Request $request)
    {
        $usuario = $request->user();
        $filtros = $this->filtros($request);

        $pendientes = $this->eventosSinLeer($usuario)
            ->selectRaw('CAST(? AS bigint), auditoria_logs.id, CAST(? AS timestamp)', [$usuario->id, now()]);
        $marcadas = DB::table('notificaciones_leidas')
            ->insertOrIgnoreUsing(['usuario_id', 'auditoria_log_id', 'leida_en'], $pendientes->toBase());

        return redirect()->route('notificaciones.index', $filtros)
            ->with('exito', $marcadas ? 'Notificaciones marcadas como leídas.' : 'No había notificaciones sin leer.');
    }

    public function abrir(Request $request, int $registro)
    {
        $usuario = $request->user();
        $evento = $this->eventos($usuario)->findOrFail($registro);
        $cita = $evento->cita()->firstOrFail();
        Gate::authorize('ver', $cita);

        DB::table('notificaciones_leidas')->insertOrIgnore([
            'usuario_id' => $usuario->id,
            'auditoria_log_id' => $evento->id,
            'leida_en' => now(),
        ]);

        return redirect()->route('citas.show', $cita);
    }

    private function filtros(Request $request): array
    {
        $tipo = $request->query('tipo');
        $buscar = $request->validate(['buscar' => Paciente::REGLAS_BUSQUEDA])['buscar'] ?? null;

        return array_filter([
            'filtro' => $request->query('filtro') === 'no-leidas' ? 'no-leidas' : null,
            'tipo' => is_string($tipo) && isset(self::TIPOS[$tipo]) ? $tipo : null,
            'buscar' => $buscar,
        ], fn ($valor) => $valor !== null && $valor !== '');
    }

    private function eventosSinLeer(Usuario $usuario): Builder
    {
        return $this->eventos($usuario)->whereNotIn('auditoria_logs.id', DB::table('notificaciones_leidas')
            ->where('usuario_id', $usuario->id)->select('auditoria_log_id'));
    }

    private function eventos(Usuario $usuario): Builder
    {
        return AuditoriaLog::query()
            ->where('tabla_afectada', 'citas')
            ->whereIn('registro_id', Cita::visiblesPara($usuario)->select('id'))
            ->where(function (Builder $consulta) {
                $consulta->where('accion', 'cancelar')
                    ->orWhere(fn (Builder $horario) => $horario->where('accion', 'reagendar')
                        ->whereRaw("((payload_cambios_json->'antes') - 'estado'::text) IS DISTINCT FROM ((payload_cambios_json->'despues') - 'estado'::text)"))
                    ->orWhere(fn (Builder $estado) => $estado->where('accion', 'cambiar_estado')
                        ->where('payload_cambios_json->despues->estado', 'confirmada'));
            });
    }
}
