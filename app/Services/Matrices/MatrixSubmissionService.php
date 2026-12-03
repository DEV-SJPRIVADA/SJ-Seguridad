<?php

namespace App\Services\Matrices;

use App\Models\Matrices\Matrix;
use App\Models\Matrices\MatrixField;
use App\Models\Matrices\MatrixSubmission;
use App\Models\Matrices\MatrixSubmissionValue;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro y edición de filas de una matriz.
 *
 * El folio se calcula con un contador por matriz bloqueado en transacción.
 */
final class MatrixSubmissionService
{
    public function __construct(
        private readonly MatrixSubmissionValidator $validator,
        private readonly MatrixAttachmentService $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(User $user, Matrix $matrix, array $payload): MatrixSubmission
    {
        return DB::transaction(function () use ($user, $matrix, $payload): MatrixSubmission {
            /** @var Matrix $locked */
            $locked = Matrix::query()->lockForUpdate()->findOrFail($matrix->id);

            if ($locked->isArchived()) {
                throw ValidationException::withMessages(['matrix' => 'La matriz está archivada.']);
            }

            $version = $locked->currentVersion;

            if ($version === null || ! $version->isPublished()) {
                throw ValidationException::withMessages(['matrix' => 'La matriz todavía no está publicada.']);
            }

            /** @var Collection<int, MatrixField> $fields */
            $fields = $version->fields()->get();

            $this->validator->validate($fields, $payload);

            $locked->increment('submission_counter');

            $submission = MatrixSubmission::create([
                'matrix_id' => $locked->id,
                'matrix_version_id' => $version->id,
                'folio' => sprintf('%s-%04d', $locked->code, (int) $locked->submission_counter),
                'status' => MatrixSubmission::STATUS_SUBMITTED,
                'created_by_user_id' => $user->id,
                'submitted_at' => now(),
            ]);

            $this->persistValues($submission, $fields, $payload);
            $this->attachments->storeForSubmission($submission, $fields, $payload, $user);

            return $submission->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(MatrixSubmission $submission, array $payload, User $user): MatrixSubmission
    {
        return DB::transaction(function () use ($submission, $payload, $user): MatrixSubmission {
            if ($submission->isArchived()) {
                throw ValidationException::withMessages(['submission' => 'El registro está archivado.']);
            }

            $version = $submission->version;

            if ($version === null) {
                throw ValidationException::withMessages(['submission' => 'El registro no tiene una versión válida.']);
            }

            /** @var Collection<int, MatrixField> $fields */
            $fields = $version->fields()->get();
            $state = $this->attachments->existingState($submission, $fields);

            $this->validator->validate($fields, $payload, $state['files'], $state['signatures'], $submission->id);

            $submission->forceFill([
                'submitted_at' => $submission->submitted_at ?? now(),
            ])->save();

            $this->persistValues($submission, $fields, $payload);
            $this->attachments->storeForSubmission($submission, $fields, $payload, $user);

            return $submission->refresh();
        });
    }

    public function archive(MatrixSubmission $submission): void
    {
        $submission->forceFill([
            'status' => MatrixSubmission::STATUS_ARCHIVED,
            'archived_at' => now(),
        ])->save();
    }

    /**
     * Valores iniciales para un registro nuevo (no pisa nada en edición).
     *
     * @param  Collection<int, MatrixField>  $fields
     * @return array<string, mixed>
     */
    public function defaultValues(Collection $fields, ?User $user = null): array
    {
        $defaults = [];

        foreach ($fields as $field) {
            if ($field->isFileType()) {
                continue;
            }

            $raw = trim((string) ($field->default_value ?? ''));

            if ($raw === '') {
                continue;
            }

            $defaults[$field->field_key] = match ($raw) {
                'today' => now()->format('Y-m-d'),
                'current_user_name' => (string) ($user?->name ?? ''),
                default => $raw,
            };
        }

        return $defaults;
    }

    /**
     * @param  Collection<int, MatrixField>  $fields
     * @param  array<string, mixed>  $payload
     */
    private function persistValues(MatrixSubmission $submission, Collection $fields, array $payload): void
    {
        $values = (array) ($payload['values'] ?? []);

        // Un campo oculto por su condición no deja valor guardado.
        $hidden = $this->validator->hiddenKeys($fields, $values);

        foreach ($fields as $field) {
            if ($field->isFileType()) {
                continue;
            }

            $raw = $values[$field->field_key] ?? null;

            if (in_array($field->field_key, $hidden, true)) {
                $raw = null;
            }

            $attributes = [
                'value_text' => null,
                'value_number' => null,
                'value_date' => null,
                'value_bool' => null,
                'value_json' => null,
            ];

            $attributes = match ($field->type) {
                MatrixField::TYPE_TEXT,
                MatrixField::TYPE_TEXTAREA => [...$attributes, 'value_text' => $this->textValue($field, $raw)],
                MatrixField::TYPE_SELECT,
                MatrixField::TYPE_RADIO => [...$attributes, 'value_text' => is_scalar($raw) ? (string) $raw : null],
                MatrixField::TYPE_NUMBER,
                MatrixField::TYPE_CURRENCY => [...$attributes, 'value_number' => is_numeric($raw) ? (float) $raw : null],
                MatrixField::TYPE_DATE => [...$attributes, 'value_date' => is_string($raw) && $raw !== '' ? $raw : null],
                MatrixField::TYPE_CHECKBOX => [
                    ...$attributes,
                    'value_json' => is_array($raw) ? array_values(array_map('strval', $raw)) : null,
                ],
                MatrixField::TYPE_TABLE => [...$attributes, 'value_json' => $this->tableValue($field, $raw)],
                default => $attributes,
            };

            MatrixSubmissionValue::query()->updateOrCreate(
                [
                    'submission_id' => $submission->id,
                    'field_id' => $field->id,
                ],
                $attributes,
            );
        }
    }

    /**
     * Normaliza filas de un campo tabla: descarta filas vacías y recorta a las columnas definidas.
     *
     * @return list<array<string, string>>|null
     */
    private function tableValue(MatrixField $field, mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $columns = array_column($field->tableColumns(), 'key');
        $rows = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }

            $clean = [];
            $hasContent = false;

            foreach ($columns as $column) {
                $cell = trim((string) ($row[$column] ?? ''));

                if ($cell !== '' && ! (bool) ($field->ruleSet()['preserve_case'] ?? false)) {
                    $cell = mb_strtoupper($cell, 'UTF-8');
                }

                if ($cell !== '') {
                    $hasContent = true;
                }

                $clean[$column] = $cell;
            }

            if ($hasContent) {
                $rows[] = $clean;
            }
        }

        return $rows === [] ? null : $rows;
    }

    private function textValue(MatrixField $field, mixed $raw): ?string
    {
        if (! is_scalar($raw)) {
            return null;
        }

        $value = trim((string) $raw);

        if ($value === '') {
            return null;
        }

        // Correos y campos con «conservar mayúsculas» no se fuerzan.
        $preserve = (bool) ($field->ruleSet()['preserve_case'] ?? false)
            || (string) ($field->ruleSet()['lookup_attribute'] ?? '') === 'email';

        if ($preserve) {
            return $value;
        }

        return mb_strtoupper($value, 'UTF-8');
    }
}
