<?php

namespace App\Services\GestionHumana;

use App\Models\ReportesNovedadesIncapacidad;
use App\Models\ReportesNovedadesPermiso;
use App\Models\ReportesNovedadesRetiro;
use App\Models\ReportesNovedadesVacacion;
use App\Support\DisplayDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Cruce entre novedades de MT-GH-04 al registrar un alta.
 *
 * Reglas de negocio (2026-12-09):
 * - Se compara el rango de fechas de la novedad nueva contra las otras tres hojas.
 *   Se excluye la hoja de origen (no detecta choques de la hoja consigo misma).
 * - Solape inclusivo: basta compartir un día.
 * - Retiros solo actúa como fuente (usa `fecha_retiro`, un día puntual) y excluye
 *   los registros anulados por soft delete. Registrar un retiro nunca pide confirmación
 *   porque ese flujo ya se valida desde Desvinculaciones
 *   (`TerminationNovedadesConflictService`).
 * - El cruce no bloquea: exige confirmación explícita (`novedad_conflict_ack`) que
 *   queda auditada con el usuario y el detalle detectado.
 */
class NovedadesOverlapService
{
    private const SHEET_LABELS = [
        'vacaciones' => 'Vacaciones',
        'incapacidades' => 'Incapacidades',
        'retiros' => 'Retiros',
        'permisos' => 'Permisos',
    ];

    /**
     * Hojas que se revisan desde una hoja de origen (todas menos ella misma).
     *
     * @return list<string>
     */
    private function targetSheets(string $originSheet): array
    {
        return array_values(array_filter(
            array_keys(self::SHEET_LABELS),
            static fn (string $sheet): bool => $sheet !== $originSheet,
        ));
    }

    /**
     * Novedades de otras hojas que se cruzan con el rango indicado.
     *
     * @return list<array{
     *     sheet: string,
     *     sheet_label: string,
     *     id: int,
     *     fecha_inicio: ?string,
     *     fecha_fin: ?string,
     *     open_ended: bool,
     *     detail: string
     * }>
     */
    public function findOverlaps(
        string $documentNumber,
        CarbonInterface|string $fechaInicio,
        CarbonInterface|string|null $fechaFin,
        string $originSheet,
    ): array {
        $documentNumber = trim($documentNumber);

        if ($documentNumber === '') {
            return [];
        }

        $rangeStart = $this->toDay($fechaInicio);
        $rangeEnd = $fechaFin !== null && trim((string) $fechaFin) !== ''
            ? $this->toDay($fechaFin)
            : null;

        if ($rangeStart === null) {
            return [];
        }

        // Si el fin viene invertido respecto al inicio, se normaliza para no perder cruces reales.
        if ($rangeEnd !== null && $rangeEnd->lt($rangeStart)) {
            [$rangeStart, $rangeEnd] = [$rangeEnd->copy(), $rangeStart->copy()];
        }

        $conflicts = [];

        foreach ($this->targetSheets($originSheet) as $sheet) {
            foreach ($this->sheetConflicts($sheet, $documentNumber, $rangeStart, $rangeEnd) as $conflict) {
                $conflicts[] = $conflict;
            }
        }

        return $conflicts;
    }

    /**
     * Cruces para varias filas a la vez (carga masiva).
     *
     * Carga por hoja y por cédula una sola vez y reutiliza la misma regla de solape
     * que el alta manual, para no repetir consultas por fila del Excel.
     *
     * @param  list<array{document_number: string, fecha_inicio: mixed, fecha_fin: mixed}>  $ranges
     * @return list<list<array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}>>
     */
    public function findOverlapsForBatch(array $ranges, string $originSheet): array
    {
        $results = array_fill(0, count($ranges), []);

        if ($ranges === []) {
            return $results;
        }

        $documents = [];
        foreach ($ranges as $range) {
            $document = trim((string) ($range['document_number'] ?? ''));
            if ($document !== '') {
                $documents[$document] = true;
            }
        }

        if ($documents === []) {
            return $results;
        }

        $documentNumbers = array_keys($documents);

        // Filas de cada hoja agrupadas por cédula: una consulta por hoja, no por fila.
        $sheetRows = [];
        foreach ($this->targetSheets($originSheet) as $sheet) {
            $sheetRows[$sheet] = $this->rowsByDocument($sheet, $documentNumbers);
        }

        foreach ($ranges as $index => $range) {
            $document = trim((string) ($range['document_number'] ?? ''));
            $rangeStart = $this->toDay($range['fecha_inicio'] ?? null);

            if ($document === '' || $rangeStart === null) {
                continue;
            }

            $rangeEnd = $this->toDay($range['fecha_fin'] ?? null);

            if ($rangeEnd !== null && $rangeEnd->lt($rangeStart)) {
                [$rangeStart, $rangeEnd] = [$rangeEnd->copy(), $rangeStart->copy()];
            }

            foreach ($sheetRows as $sheet => $rowsByDocument) {
                $rows = $rowsByDocument[$document] ?? [];

                if ($rows === []) {
                    continue;
                }

                foreach ($this->conflictsForRows($sheet, $rows, $rangeStart, $rangeEnd) as $conflict) {
                    $results[$index][] = $conflict;
                }
            }
        }

        return $results;
    }

    /**
     * Verifica el cruce y exige confirmación cuando existe.
     *
     * Devuelve los conflictos detectados para persistirlos en auditoría.
     *
     * @return list<array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}>
     *
     * @throws ValidationException
     */
    public function assertAcknowledged(
        string $documentNumber,
        CarbonInterface|string $fechaInicio,
        CarbonInterface|string|null $fechaFin,
        string $originSheet,
        bool $acknowledged,
    ): array {
        $conflicts = $this->findOverlaps($documentNumber, $fechaInicio, $fechaFin, $originSheet);

        if ($conflicts === []) {
            return [];
        }

        if ($acknowledged) {
            return $conflicts;
        }

        $messages = array_map(
            static fn (array $conflict): string => $conflict['detail'],
            $conflicts,
        );

        throw ValidationException::withMessages([
            'novedad_conflict_ack' => array_values(array_filter([
                'Esta persona ya tiene novedades que se cruzan con esas fechas. Revise el detalle y confirme el registro.',
                ...$messages,
            ])),
        ]);
    }

    /**
     * Metadata de auditoría con el detalle de los cruces aprobados.
     *
     * @param  list<array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}>  $conflicts
     * @return array<string, mixed>
     */
    public function approvalAuditMetadata(array $conflicts): array
    {
        return [
            'novedad_conflict_approved' => true,
            'novedad_conflict_count' => count($conflicts),
            'novedad_conflicts' => array_map(
                static fn (array $conflict): array => [
                    'sheet' => $conflict['sheet'],
                    'sheet_label' => $conflict['sheet_label'],
                    'id' => $conflict['id'],
                    'fecha_inicio' => $conflict['fecha_inicio'],
                    'fecha_fin' => $conflict['fecha_fin'],
                    'open_ended' => $conflict['open_ended'],
                ],
                $conflicts,
            ),
        ];
    }

    /**
     * Cruces de una hoja concreta contra el rango consultado.
     *
     * @return list<array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}>
     */
    private function sheetConflicts(
        string $sheet,
        string $documentNumber,
        Carbon $rangeStart,
        ?Carbon $rangeEnd,
    ): array {
        $rows = $this->rowsByDocument($sheet, [$documentNumber]);

        return $this->conflictsForRows($sheet, $rows[$documentNumber] ?? [], $rangeStart, $rangeEnd);
    }

    /**
     * Filas de una hoja agrupadas por cédula (una consulta por hoja).
     *
     * @param  list<string>  $documentNumbers
     * @return array<string, list<object>>
     */
    private function rowsByDocument(string $sheet, array $documentNumbers): array
    {
        $rows = match ($sheet) {
            'vacaciones' => ReportesNovedadesVacacion::query()
                ->whereIn('document_number', $documentNumbers)
                ->get(['document_number', 'id', 'novedad', 'fecha_inicio', 'fecha_fin']),
            'incapacidades' => ReportesNovedadesIncapacidad::query()
                ->whereIn('document_number', $documentNumbers)
                ->get(['document_number', 'id', 'tipo_incapacidad', 'fecha_inicio', 'fecha_fin']),
            'permisos' => ReportesNovedadesPermiso::query()
                ->whereIn('document_number', $documentNumbers)
                ->get(['document_number', 'id', 'novedad', 'fecha_inicio', 'fecha_fin']),
            'retiros' => ReportesNovedadesRetiro::query()
                ->whereIn('document_number', $documentNumbers)
                ->whereNotNull('fecha_retiro')
                ->get(['document_number', 'id', 'novedad', 'fecha_retiro']),
            default => [],
        };

        $grouped = [];

        foreach ($rows as $row) {
            $document = trim((string) $row->document_number);
            if ($document === '') {
                continue;
            }

            $grouped[$document][] = $row;
        }

        return $grouped;
    }

    /**
     * Cruces de un conjunto de filas de una hoja contra el rango consultado.
     *
     * @param  iterable<object>  $rows
     * @return list<array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}>
     */
    private function conflictsForRows(string $sheet, iterable $rows, Carbon $rangeStart, ?Carbon $rangeEnd): array
    {
        if ($sheet === 'retiros') {
            return $this->retirosConflicts($rows, $rangeStart, $rangeEnd);
        }

        return $this->dateRangeConflicts(
            $rows,
            $sheet,
            static fn ($row): string => (string) ($row->novedad ?? $row->tipo_incapacidad ?? ''),
            $rangeStart,
            $rangeEnd,
        );
    }

    /**
     * Hojas con `fecha_inicio` + `fecha_fin` (vacaciones, incapacidades, permisos).
     *
     * @param  iterable<object>  $rows
     * @return list<array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}>
     */
    private function dateRangeConflicts(
        iterable $rows,
        string $sheet,
        callable $extra,
        Carbon $rangeStart,
        ?Carbon $rangeEnd,
    ): array {
        $out = [];

        foreach ($rows as $row) {
            $start = $this->toDay($row->fecha_inicio ?? null);
            if ($start === null) {
                continue;
            }

            $openEnded = ($row->fecha_fin ?? null) === null;
            $end = $openEnded ? null : $this->toDay($row->fecha_fin);

            if (! $this->rangesOverlap($rangeStart, $rangeEnd, $start, $end)) {
                continue;
            }

            $out[] = $this->conflictPayload(
                sheet: $sheet,
                id: (int) $row->id,
                start: $start,
                end: $end,
                openEnded: $openEnded,
                extra: (string) $extra($row),
            );
        }

        return $out;
    }

    /**
     * Retiros: un solo día (`fecha_retiro`) y sin contar los anulados (soft delete).
     *
     * @param  iterable<object>  $rows
     * @return list<array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}>
     */
    private function retirosConflicts(
        iterable $rows,
        Carbon $rangeStart,
        ?Carbon $rangeEnd,
    ): array {
        $out = [];

        foreach ($rows as $row) {
            $day = $this->toDay($row->fecha_retiro);
            if ($day === null) {
                continue;
            }

            if (! $this->rangesOverlap($rangeStart, $rangeEnd, $day, $day)) {
                continue;
            }

            $out[] = $this->conflictPayload(
                sheet: 'retiros',
                id: (int) $row->id,
                start: $day,
                end: $day,
                openEnded: false,
                extra: (string) ($row->novedad ?: ''),
            );
        }

        return $out;
    }

    /**
     * Solape inclusivo. Si el fin del rango consultado o de la novedad es null,
     * el rango se considera abierto hacia adelante.
     */
    private function rangesOverlap(
        Carbon $rangeStart,
        ?Carbon $rangeEnd,
        Carbon $noveltyStart,
        ?Carbon $noveltyEnd,
    ): bool {
        // La novedad existente sin fecha fin sigue vigente: se cruza si termina
        // el rango consultado en o después de su inicio.
        if ($noveltyEnd === null) {
            return ($rangeEnd ?? $rangeStart)->gte($noveltyStart);
        }

        // El rango consultado sin fecha fin abarca hacia adelante.
        if ($rangeEnd === null) {
            return $noveltyEnd->gte($rangeStart);
        }

        return $rangeStart->lte($noveltyEnd) && $noveltyStart->lte($rangeEnd);
    }

    private function toDay(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return $value instanceof CarbonInterface
                ? Carbon::instance($value)->startOfDay()
                : Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{sheet: string, sheet_label: string, id: int, fecha_inicio: ?string, fecha_fin: ?string, open_ended: bool, detail: string}
     */
    private function conflictPayload(
        string $sheet,
        int $id,
        Carbon $start,
        ?Carbon $end,
        bool $openEnded,
        string $extra,
    ): array {
        $label = self::SHEET_LABELS[$sheet] ?? $sheet;
        $label = trim($extra) !== '' ? "{$label} ({$extra})" : $label;

        $range = DisplayDate::date($start);
        $range .= $openEnded
            ? ' → sin fecha fin (vigente)'
            : (' → '.DisplayDate::date($end));

        return [
            'sheet' => $sheet,
            'sheet_label' => self::SHEET_LABELS[$sheet] ?? $sheet,
            'id' => $id,
            'fecha_inicio' => $start->toDateString(),
            'fecha_fin' => $end?->toDateString(),
            'open_ended' => $openEnded,
            'detail' => "{$label}: {$range}.",
        ];
    }
}
