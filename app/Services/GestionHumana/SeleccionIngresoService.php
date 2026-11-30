<?php

namespace App\Services\GestionHumana;

use App\Models\PayrollCatalogItem;
use App\Models\SeleccionIngreso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SeleccionIngresoService
{
    /**
     * @param  array{
     *     q?: string|null,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     asistencia_from?: string|null,
     *     asistencia_to?: string|null,
     *     estado_code?: string|null,
     *     commercial_client_id?: int|string|null,
     *     responsable_user_id?: int|string|null,
     *     city_code?: string|null,
     *     position_code?: string|null,
     * }  $filters
     * @return Builder<SeleccionIngreso>
     */
    public function filteredQuery(array $filters, bool $ordered = true): Builder
    {
        $query = SeleccionIngreso::query()
            ->with(['commercialClient:id,name', 'uniform:id,name', 'responsable:id,name']);

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('document_number', 'like', $like)
                    ->orWhere('full_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('estado_name', 'like', $like)
                    ->orWhere('jefe_ope', 'like', $like)
                    ->orWhere('observaciones', 'like', $like);
            });
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $query->whereDate('fecha_ingreso', '>=', $dateFrom);
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            $query->whereDate('fecha_ingreso', '<=', $dateTo);
        }

        $asistenciaFrom = trim((string) ($filters['asistencia_from'] ?? ''));
        if ($asistenciaFrom !== '') {
            $query->whereDate('fecha_asistencia', '>=', $asistenciaFrom);
        }

        $asistenciaTo = trim((string) ($filters['asistencia_to'] ?? ''));
        if ($asistenciaTo !== '') {
            $query->whereDate('fecha_asistencia', '<=', $asistenciaTo);
        }

        $estadoCode = trim((string) ($filters['estado_code'] ?? ''));
        if ($estadoCode !== '') {
            $query->where('estado_code', $estadoCode);
        }

        $clientId = $filters['commercial_client_id'] ?? null;
        if ($clientId !== null && $clientId !== '') {
            $query->where('commercial_client_id', (int) $clientId);
        }

        $responsableId = $filters['responsable_user_id'] ?? null;
        if ($responsableId !== null && $responsableId !== '') {
            $query->where('responsable_user_id', (int) $responsableId);
        }

        $cityCode = trim((string) ($filters['city_code'] ?? ''));
        if ($cityCode !== '') {
            $query->where('city_code', $cityCode);
        }

        $positionCode = trim((string) ($filters['position_code'] ?? ''));
        if ($positionCode !== '') {
            $query->where('position_code', $positionCode);
        }

        // Orden por defecto: ingresos registrados más recientes primero (no por fecha de ingreso planificada).
        if ($ordered) {
            $query->orderByDesc('created_at')->orderByDesc('id');
        }

        return $query;
    }

    /**
     * @return Collection<int, SeleccionIngreso>
     */
    public function findDuplicatesByDocument(string $documentNumber, ?int $excludeId = null): Collection
    {
        $documentNumber = trim($documentNumber);

        if ($documentNumber === '') {
            return collect();
        }

        $query = SeleccionIngreso::query()
            ->where('document_number', $documentNumber)
            ->orderByDesc('fecha_ingreso')
            ->orderByDesc('id');

        if ($excludeId !== null) {
            $query->whereKeyNot($excludeId);
        }

        return $query->get(['id', 'document_number', 'full_name', 'fecha_ingreso', 'commercial_client_id']);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function payloadWithSnapshots(array $validated): array
    {
        $city = $this->activeCatalogName('city', (string) $validated['city_code']);
        $position = $this->activeCatalogName('position', (string) $validated['position_code']);
        // RH, cliente, dotación y fecha de ingreso pueden venir vacíos si el estado no es CONTRATADO.
        $bloodCode = $this->nullableText($validated['blood_type_code'] ?? null);
        $blood = $bloodCode !== null ? $this->activeCatalogName('blood_type', $bloodCode) : null;
        $estado = $this->activeCatalogName('ingreso_estado', (string) $validated['estado_code']);
        $jefeOperativo = $this->activeCatalogName('jefe_operativo', (string) ($validated['jefe_ope_code'] ?? ''));

        return [
            'document_number' => trim((string) $validated['document_number']),
            'full_name' => trim((string) $validated['full_name']),
            'email' => trim((string) $validated['email']) ?: '',
            'phone' => trim((string) $validated['phone']),
            'city_code' => (string) $validated['city_code'],
            'city_name' => $city,
            'position_code' => (string) $validated['position_code'],
            'position_name' => $position,
            'commercial_client_id' => ($validated['commercial_client_id'] ?? null) ? (int) $validated['commercial_client_id'] : null,
            'shirt_size' => $this->nullableText($validated['shirt_size'] ?? null),
            'pants_size' => $this->nullableText($validated['pants_size'] ?? null),
            'shoes_size' => $this->nullableText($validated['shoes_size'] ?? null),
            'requisition_uniform_id' => ($validated['requisition_uniform_id'] ?? null) ? (int) $validated['requisition_uniform_id'] : null,
            'fecha_ingreso' => ($validated['fecha_ingreso'] ?? null) ?: null,
            'fecha_asistencia' => $validated['fecha_asistencia'] ?: null,
            'estado_code' => (string) $validated['estado_code'],
            'estado_name' => $estado,
            'blood_type_code' => $bloodCode,
            'blood_type_name' => $blood,
            'reemplaza_cedula' => ($validated['reemplaza_cedula'] ?? null) ? trim((string) $validated['reemplaza_cedula']) : null,
            'reemplaza_a' => trim((string) $validated['reemplaza_a']) ?: '',
            'responsable_user_id' => (int) $validated['responsable_user_id'],
            // Opcional: la columna es NOT NULL con default '' (el listado muestra «—»).
            'referido' => trim((string) ($validated['referido'] ?? '')),
            'jefe_ope_code' => (string) ($validated['jefe_ope_code'] ?? ''),
            'jefe_ope' => $jefeOperativo,
            'observaciones' => $this->nullableText($validated['observaciones'] ?? null),
        ];
    }

    /**
     * @return list<array{id: int, full_name: string, fecha_ingreso: string|null}>
     */
    public function duplicateSummaries(Collection $matches): array
    {
        return $matches
            ->map(fn (SeleccionIngreso $row): array => [
                'id' => $row->id,
                'full_name' => $row->full_name,
                'fecha_ingreso' => optional($row->fecha_ingreso)?->format('Y-m-d'),
            ])
            ->values()
            ->all();
    }

    private function activeCatalogName(string $type, string $code): string
    {
        $item = PayrollCatalogItem::query()
            ->ofType($type)
            ->active()
            ->where('code', $code)
            ->first();

        return $item?->name ?? $code;
    }

    private function nullableText(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
