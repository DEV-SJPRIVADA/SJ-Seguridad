<?php

namespace App\Exports;

use App\Models\Matrices\MatrixField;
use App\Models\Matrices\MatrixSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export de registros de una matriz.
 *
 * La hoja «Registros» mantiene el formato histórico (folio, estado, autor,
 * fecha y un campo por columna). Los campos tipo tabla se resumen ahí como
 * número de filas y se detallan en una hoja por campo, con una fila por línea.
 */
class MatrixSubmissionsExport extends BaseExport
{
    /**
     * @param  Builder<MatrixSubmission>  $query
     * @param  Collection<int, MatrixField>  $tableFields
     * @param  array<int, array<string, mixed>>  $columns
     */
    public function __construct(
        protected Builder $query,
        protected Collection $tableFields,
        array $columns,
        string $fileName,
        string $title,
        protected int $chunkSize = 500,
    ) {
        parent::__construct(collect(), $columns, $fileName, $title);
    }

    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $mainSheet = $spreadsheet->getActiveSheet();
        $mainSheet->setTitle('Registros');

        // Detalle de tablas acumulado mientras se recorre la consulta por bloques.
        /** @var array<int, array<int, array{folio: string, index: int, data: array<string, string>}>> $details */
        $details = [];

        $startRow = $this->writeHeaderBlock($mainSheet);
        $row = $startRow;

        $model = $this->query->getModel();
        $chunkQuery = clone $this->query;
        $chunkQuery->reorder();

        $chunkQuery->chunkById(
            $this->chunkSize,
            function (Collection $records) use ($mainSheet, &$row, &$details): void {
                foreach ($records as $record) {
                    $this->writeDataRowAt($mainSheet, $row, $record);
                    $row++;

                    foreach ($this->tableFields as $field) {
                        $value = $record->values->firstWhere('field_id', $field->id);
                        $rows = (array) ($value?->value_json ?? []);

                        foreach ($rows as $index => $data) {
                            $details[$field->id][] = [
                                'folio' => (string) $record->folio,
                                'index' => $index + 1,
                                'data' => is_array($data) ? $data : [],
                            ];
                        }
                    }
                }
            },
            $model->getQualifiedKeyName(),
            $model->getKeyName(),
        );

        $this->applySheetChrome($mainSheet, $startRow - 1, max($row - 1, $startRow - 1));

        foreach ($this->tableFields as $field) {
            $this->writeDetailSheet($spreadsheet, $field, $details[$field->id] ?? []);
        }

        return $this->streamSpreadsheet($spreadsheet);
    }

    /**
     * Hoja de detalle: folio, número de fila y una columna por columna de la tabla.
     *
     * @param  array<int, array{folio: string, index: int, data: array<string, string>}>  $rows
     */
    private function writeDetailSheet(Spreadsheet $spreadsheet, MatrixField $field, array $rows): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle(Str::limit('Tabla '.$field->label, 28, ''));

        $tableColumns = $field->tableColumns();

        $columns = [
            ['key' => fn (array $row): string => $row['folio'], 'label' => 'Folio'],
            ['key' => fn (array $row): int => $row['index'], 'label' => 'Fila'],
        ];

        foreach ($tableColumns as $column) {
            $columns[] = [
                'key' => fn (array $row): string => (string) ($row['data'][$column['key']] ?? ''),
                'label' => $column['label'],
            ];
        }

        // Se reutiliza el formato del módulo (título, encabezados azules, bordes).
        (new BaseExport(collect($rows), $columns, $this->fileName, $field->label))->writeTo($sheet);
    }
}
