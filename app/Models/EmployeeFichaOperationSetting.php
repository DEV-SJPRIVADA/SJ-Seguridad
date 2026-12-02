<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Parámetro único de operación de Ficha empleados.
 *
 * `queues_require_ficha` decide cuándo se abren las colas de cursos, acreditaciones
 * y psicofísicos: activado (valor por defecto) exige que la persona esté en ficha;
 * desactivado las abre al marcar Contratado, como antes.
 *
 * `contract_requires_complete_ficha` (desactivado por defecto) retrasa En ficha
 * hasta generar la carta de contratación, y exige ficha completa para esa carta.
 */
class EmployeeFichaOperationSetting extends Model
{
    protected $table = 'employee_ficha_operation_settings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'queues_require_ficha',
        'contract_requires_complete_ficha',
        'updated_by',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'queues_require_ficha' => true,
        'contract_requires_complete_ficha' => false,
    ];

    protected function casts(): array
    {
        return [
            'queues_require_ficha' => 'boolean',
            'contract_requires_complete_ficha' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Fila única del parámetro; la crea con el valor por defecto si aún no existe.
     */
    public static function singleton(): self
    {
        $existing = static::query()->orderBy('id')->first();

        if ($existing !== null) {
            return $existing;
        }

        return static::query()->create([
            'queues_require_ficha' => true,
            'contract_requires_complete_ficha' => false,
        ]);
    }

    /**
     * Lectura segura del parámetro: si la fila no existe todavía, aplica el valor por defecto.
     */
    public static function queuesRequireFicha(): bool
    {
        $setting = static::query()->orderBy('id')->first();

        return $setting?->queues_require_ficha ?? true;
    }

    /**
     * Carta de Pendientes exige ficha completa y, al generarla, pasa a En ficha.
     * Sin fila todavía, el valor por defecto es desactivado (flujo actual).
     */
    public static function contractRequiresCompleteFicha(): bool
    {
        $setting = static::query()->orderBy('id')->first();

        return (bool) ($setting?->contract_requires_complete_ficha ?? false);
    }
}
