<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Presupuesto extends Model
{
    public const ESTADOS = ['borrador', 'aceptado', 'pagado', 'anulado'];

    public const DIAS_SALDO_ANTIGUO = 30;

    protected $table = 'presupuestos';

    protected $fillable = ['paciente_id', 'doctor_id', 'estado', 'total_calculado'];

    protected function casts(): array
    {
        return ['total_calculado' => 'decimal:2'];
    }

    #[Scope]
    protected function conSaldoPendiente(Builder $consulta): void
    {
        $consulta->where('presupuestos.estado', 'aceptado')
            ->where('presupuestos.total_calculado', '>', fn ($pagos) => $pagos->from('pagos')
                ->whereColumn('pagos.presupuesto_id', 'presupuestos.id')
                ->where('pagos.estado', 'vigente')
                ->selectRaw('COALESCE(SUM(pagos.monto), 0)'));
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePresupuesto::class, 'presupuesto_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'presupuesto_id');
    }

    public function subtotal(): float
    {
        return (float) $this->detalles->sum('subtotal');
    }

    public function descuento(): float
    {
        return $this->subtotal() - (float) $this->total_calculado;
    }

    public function saldoPendiente(): float
    {
        $pagado = (float) $this->pagos()->where('estado', 'vigente')->sum('monto');

        return round((float) $this->total_calculado - $pagado, 2);
    }
}
