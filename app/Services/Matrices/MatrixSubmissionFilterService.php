<?php

namespace App\Services\Matrices;

use App\Models\Matrices\MatrixSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros compartidos por el listado y el export.
 */
final class MatrixSubmissionFilterService
{
    /**
     * @return array<string, mixed>
     */
    public function fromRequest(Request $request): array
    {
        return [
            'q' => $request->string('q')->toString(),
            'status' => $request->string('status')->toString(),
            'from' => $request->string('from')->toString(),
            'to' => $request->string('to')->toString(),
            'fields' => $request->input('fields', []),
        ];
    }

    /**
     * @param  Builder<MatrixSubmission>  $query
     * @param  array<string, mixed>  $filters
     */
    public function apply(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['q'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';

            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('matrix_submissions.folio', 'like', $like)
                    ->orWhereHas('creator', fn (Builder $creator) => $creator->where('name', 'like', $like))
                    // Busca también en lo escrito en los campos de texto del registro.
                    ->orWhereHas('values', fn (Builder $value) => $value->where('value_text', 'like', $like));
            });
        }

        $status = (string) ($filters['status'] ?? '');

        if (in_array($status, ['draft', 'submitted', 'archived'], true)) {
            $query->where('matrix_submissions.status', $status);
        }

        $from = (string) ($filters['from'] ?? '');

        if ($from !== '') {
            $query->whereDate('matrix_submissions.created_at', '>=', $from);
        }

        $to = (string) ($filters['to'] ?? '');

        if ($to !== '') {
            $query->whereDate('matrix_submissions.created_at', '<=', $to);
        }

        $fieldFilters = $filters['fields'] ?? [];

        if (is_array($fieldFilters)) {
            foreach ($fieldFilters as $fieldKey => $value) {
                if (! is_string($fieldKey) || $fieldKey === '' || ! is_scalar($value) || (string) $value === '') {
                    continue;
                }

                $term = (string) $value;

                $query->whereHas('values', function (Builder $valueQuery) use ($fieldKey, $term): void {
                    $valueQuery
                        ->whereHas('field', fn (Builder $field) => $field->where('field_key', $fieldKey))
                        ->where(function (Builder $inner) use ($term): void {
                            // Listas: opción exacta. Texto/número/fecha: coincidencia parcial o exacta.
                            $inner->where('value_text', $term)
                                ->orWhere('value_text', 'like', '%'.$this->escapeLike($term).'%')
                                ->orWhere('value_json', 'like', '%"'.$this->escapeLike($term).'"%')
                                ->orWhere('value_number', is_numeric($term) ? (float) $term : -1)
                                ->orWhereDate('value_date', $term);
                        });
                });
            }
        }
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
