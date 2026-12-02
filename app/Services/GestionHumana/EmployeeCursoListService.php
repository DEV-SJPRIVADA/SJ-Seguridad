<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeCurso;
use App\Models\EmployeeFichaProfile;
use App\Support\DocumentNumberListParser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class EmployeeCursoListService
{
    public function __construct(
        private readonly DocumentNumberListParser $documentNumberListParser,
    ) {}

    /**
     * @param  array{
     *     document_number?: string|null,
     *     document_numbers?: list<string>|string|null,
     *     full_name?: string|null,
     *     cargo?: string|null,
     *     curso_tipo_id?: int|string|null,
     *     vigencia?: string|null,
     *     estado?: string|null,
     *     solo_actualizar?: bool|string|null,
     *     sin_documento?: bool|string|null,
     *     en_perfil?: string|null,
     *     solo_activos_ficha?: bool|string|null,
     *     fecha_desde?: string|null,
     *     fecha_hasta?: string|null,
     * }  $filters
     */
    public function filteredQuery(array $filters, bool $ordered = true): Builder
    {
        $query = EmployeeCurso::query()->with(['cursoTipo', 'cursoEscuela']);

        // Dashboard mantiene solo activos en Ficha; Registros lista todos (con/sin perfil).
        if (filter_var($filters['solo_activos_ficha'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->constrainToActiveFicha($query);
        }

        $this->applyEnPerfilFilter($query, (string) ($filters['en_perfil'] ?? ''));

        if ($ordered) {
            $query->orderByDesc('fecha_expedicion')->orderByDesc('id');
        }

        $cedula = trim((string) ($filters['document_number'] ?? ''));
        if ($cedula !== '') {
            $query->where('document_number', 'like', '%'.$cedula.'%');
        }

        $documentNumbers = $this->documentNumberListParser->fromInput($filters['document_numbers'] ?? null);
        if ($documentNumbers !== []) {
            $query->whereIn(
                'document_number',
                $this->documentNumberListParser->lookupValues($documentNumbers),
            );
        }

        $name = trim((string) ($filters['full_name'] ?? ''));
        if ($name !== '') {
            $query->where('full_name', 'like', '%'.$name.'%');
        }

        // Cargo en vivo desde la ficha del empleado (misma cédula), no snapshot del curso.
        $cargo = trim((string) ($filters['cargo'] ?? ''));
        if ($cargo !== '' && $cargo !== 'todos') {
            $query->whereExists(function ($sub) use ($cargo): void {
                $sub->selectRaw('1')
                    ->from('employee_ficha_profiles')
                    ->whereColumn(
                        'employee_ficha_profiles.document_number',
                        'employee_cursos.document_number',
                    )
                    ->where('employee_ficha_profiles.position_name', $cargo);
            });
        }

        $tipoId = $filters['curso_tipo_id'] ?? null;
        if ($tipoId !== null && $tipoId !== '') {
            $query->where('curso_tipo_id', (int) $tipoId);
        }

        $estado = $filters['estado'] ?? null;
        if (is_string($estado) && $estado !== '' && $estado !== 'todos') {
            $query->where('estado', $estado);
        }

        $fechaDesde = trim((string) ($filters['fecha_desde'] ?? ''));
        if ($fechaDesde !== '') {
            $query->whereDate('fecha_expedicion', '>=', $fechaDesde);
        }

        $fechaHasta = trim((string) ($filters['fecha_hasta'] ?? ''));
        if ($fechaHasta !== '') {
            $query->whereDate('fecha_expedicion', '<=', $fechaHasta);
        }

        if (filter_var($filters['sin_documento'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where(function (Builder $inner): void {
                $inner->whereNull('document_path')
                    ->orWhere('document_path', '');
            });
        }

        $soloActualizar = filter_var($filters['solo_actualizar'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $vigencia = strtoupper(trim((string) ($filters['vigencia'] ?? '')));

        if ($soloActualizar) {
            $vigencia = 'ACTUALIZAR';
        }

        if (in_array($vigencia, EmployeeCurso::VIGENCIAS, true)) {
            $actualizarThreshold = EmployeeCurso::vigenciaThreshold(Carbon::today())->toDateString();
            $vencidoThreshold = EmployeeCurso::vencidoThreshold(Carbon::today())->toDateString();

            if ($vigencia === EmployeeCurso::VIGENCIA_VENCIDO) {
                $query->whereDate('fecha_expedicion', '<=', $vencidoThreshold);
            } elseif ($vigencia === EmployeeCurso::VIGENCIA_ACTUALIZAR) {
                $query->whereDate('fecha_expedicion', '<', $actualizarThreshold)
                    ->whereDate('fecha_expedicion', '>', $vencidoThreshold);
            } else {
                $query->whereDate('fecha_expedicion', '>=', $actualizarThreshold);
            }
        }

        return $query;
    }

    /**
     * Dashboard: solo personal con ficha activa.
     */
    private function constrainToActiveFicha(Builder $query): void
    {
        $query->whereExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('employee_ficha_profiles')
                ->whereColumn(
                    'employee_ficha_profiles.document_number',
                    'employee_cursos.document_number',
                )
                ->where('employee_ficha_profiles.employment_status', EmployeeFichaProfile::STATUS_ACTIVO);
        });
    }

    /**
     * Filtro chip: `1`/`si` = tiene fila en employee_ficha_profiles; `0`/`no` = sin perfil; vacío = todos.
     */
    private function applyEnPerfilFilter(Builder $query, string $raw): void
    {
        $normalized = strtolower(trim($raw));

        if (in_array($normalized, ['1', 'si', 'sí', 'true'], true)) {
            $query->whereExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('employee_ficha_profiles')
                    ->whereColumn(
                        'employee_ficha_profiles.document_number',
                        'employee_cursos.document_number',
                    );
            });

            return;
        }

        if (in_array($normalized, ['0', 'no', 'false'], true)) {
            $query->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('employee_ficha_profiles')
                    ->whereColumn(
                        'employee_ficha_profiles.document_number',
                        'employee_cursos.document_number',
                    );
            });
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->filteredQuery($filters)->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, EmployeeCurso>
     */
    public function all(array $filters): Collection
    {
        return $this->filteredQuery($filters)->get();
    }

    /**
     * Cargo (position_name) en vivo por cédula, para listado y export.
     * Si una cédula tuviera más de una ficha, se usa la de mayor id.
     *
     * @param  iterable<int, string|null>  $documentNumbers
     * @return Collection<string, string>
     */
    public function positionNamesByDocument(iterable $documentNumbers): Collection
    {
        $docs = collect($documentNumbers)
            ->filter(fn ($doc): bool => filled($doc))
            ->map(fn ($doc): string => (string) $doc)
            ->unique()
            ->values();

        if ($docs->isEmpty()) {
            return collect();
        }

        return EmployeeFichaProfile::query()
            ->whereIn('document_number', $docs->all())
            ->orderBy('id')
            ->get(['document_number', 'position_name'])
            ->mapWithKeys(fn (EmployeeFichaProfile $profile): array => [
                (string) $profile->document_number => trim((string) ($profile->position_name ?? '')),
            ]);
    }

    /**
     * Cargos distintos existentes en Ficha, para el filtro searchable.
     *
     * @return list<array{value: string, label: string}>
     */
    public function cargoFilterOptions(): array
    {
        $values = EmployeeFichaProfile::query()
            ->whereNotNull('position_name')
            ->where('position_name', '!=', '')
            ->distinct()
            ->orderBy('position_name')
            ->pluck('position_name')
            ->map(fn ($value): string => trim((string) $value))
            ->filter(fn (string $value): bool => $value !== '')
            ->unique()
            ->values();

        $options = [
            ['value' => '', 'label' => 'Todos'],
        ];

        foreach ($values as $value) {
            $options[] = ['value' => $value, 'label' => $value];
        }

        return $options;
    }
}
