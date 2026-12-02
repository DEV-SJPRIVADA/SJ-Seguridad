<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeFichaOperationSetting;
use App\Models\EmployeeFichaProfile;
use App\Models\PersonalRequisitionFichaEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Criterio único de apertura operativa de Gestión Humana.
 *
 * Con `queues_require_ficha` activado, las colas de cursos, acreditaciones y
 * psicofísicos ocultan a quien tiene una entrada **pendiente** en Ficha (aún sin
 * `moved_to_ficha_at`). Desactivado, se abren desde Contratado, como antes.
 *
 * Los registros históricos sin entrada vinculada (legado / import masivo directo)
 * no se ocultan: solo se filtra el flujo Contratado → En ficha.
 */
final class EmployeeOperationalGate
{
    public const MESSAGE_QUEUE_CLOSED = 'Esta persona aún no está en ficha. Complete «Gestionar empleado» para habilitar cursos, acreditaciones y psicofísicos.';

    public function __construct(
        private readonly EmployeeFichaMandatoryFields $mandatoryFields,
    ) {}

    public function queuesRequireFicha(): bool
    {
        return EmployeeFichaOperationSetting::queuesRequireFicha();
    }

    /**
     * Carta de Pendientes bloqueada hasta ficha completa; al generarla pasa a En ficha.
     */
    public function contractRequiresCompleteFicha(): bool
    {
        return EmployeeFichaOperationSetting::contractRequiresCompleteFicha();
    }

    public function profileHasMandatoryFields(?EmployeeFichaProfile $profile): bool
    {
        return $this->mandatoryFields->isComplete($profile);
    }

    /**
     * Con el segundo parámetro activo, Gestionar empleado guarda el perfil
     * pero no marca En ficha: eso ocurre al generar la carta.
     */
    public function shouldPromotePendingOnManage(): bool
    {
        return ! $this->contractRequiresCompleteFicha();
    }

    /**
     * Una entrada pendiente está operativamente cerrada cuando el parámetro exige ficha.
     */
    public function isOperationallyOpen(?PersonalRequisitionFichaEntry $entry): bool
    {
        if (! $this->queuesRequireFicha()) {
            return true;
        }

        // Sin entrada (legado / import directo) no hay nada que cerrar.
        if ($entry === null) {
            return true;
        }

        return $entry->moved_to_ficha_at !== null;
    }

    /**
     * Filtra una consulta de cola (cursos / acreditaciones) por entrada en ficha.
     * Oculta filas cuya cédula sigue en Pendientes; no hace nada con el parámetro apagado.
     *
     * @param  Builder<*>  $query
     */
    public function applyToQueueQuery(Builder $query, string $documentColumn = 'document_number'): void
    {
        if (! $this->queuesRequireFicha()) {
            return;
        }

        $table = $query->getModel()->getTable();

        $query->whereNotExists(function ($sub) use ($table, $documentColumn): void {
            $sub->selectRaw('1')
                ->from('personal_requisition_ficha_entries')
                ->whereColumn('personal_requisition_ficha_entries.hired_document', $table.'.'.$documentColumn)
                ->whereNull('personal_requisition_ficha_entries.moved_to_ficha_at');
        });
    }

    /**
     * Filtra una consulta de perfiles (psicofísicos, lookups) por entrada en ficha.
     *
     * @param  Builder<EmployeeFichaProfile>  $query
     */
    public function applyToProfileQuery(Builder $query): void
    {
        if (! $this->queuesRequireFicha()) {
            return;
        }

        $query->whereNotExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('personal_requisition_ficha_entries')
                ->whereColumn(
                    'personal_requisition_ficha_entries.hired_document',
                    'employee_ficha_profiles.document_number'
                )
                ->whereNull('personal_requisition_ficha_entries.moved_to_ficha_at');
        });
    }

    /**
     * Verifica que una entrada pueda operar colas; lanza error de validación legible en UI.
     *
     * @throws ValidationException
     */
    public function assertEntryOpen(?PersonalRequisitionFichaEntry $entry): void
    {
        if ($this->isOperationallyOpen($entry)) {
            return;
        }

        throw ValidationException::withMessages([
            'document_number' => self::MESSAGE_QUEUE_CLOSED,
        ]);
    }

    /**
     * Verifica por cédula (altas y lookups que solo reciben documento).
     *
     * @throws ValidationException
     */
    public function assertDocumentOpen(string $documentNumber): void
    {
        if (! $this->queuesRequireFicha()) {
            return;
        }

        if (! $this->hasPendingEntry($documentNumber)) {
            return;
        }

        throw ValidationException::withMessages([
            'document_number' => self::MESSAGE_QUEUE_CLOSED,
        ]);
    }

    /**
     * La cédula sigue en Pendientes (contratada y aún sin ficha).
     */
    public function hasPendingEntry(string $documentNumber): bool
    {
        $documentNumber = trim($documentNumber);

        if ($documentNumber === '') {
            return false;
        }

        return PersonalRequisitionFichaEntry::query()
            ->whereNull('moved_to_ficha_at')
            ->where(function (Builder $query) use ($documentNumber): void {
                $query->where('hired_document', $documentNumber)
                    ->orWhereHas('profile', static function (Builder $profile) use ($documentNumber): void {
                        $profile->where('document_number', $documentNumber);
                    });
            })
            ->exists();
    }
}
