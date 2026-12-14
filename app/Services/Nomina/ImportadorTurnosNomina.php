<?php

namespace App\Services\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\Turno;
use App\Services\Nomina\Dto\TurnoNomina;
use App\Support\SpreadsheetCellReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Importa turnos desde Excel o CSV.
 *
 * Columnas esperadas en la fila 1: FECHA, CEDULA, ENTRADA1, SALIDA1 y,
 * opcionalmente, ENTRADA2 y SALIDA2. Cada fila reemplaza los turnos del día
 * para el empleado indicado, dentro de una sola transacción.
 */
class ImportadorTurnosNomina
{
    public function __construct(
        private readonly ValidadorTurnos $validador,
    ) {}

    /**
     * @return array{dias: int, turnos: int, skipped: int, empty_rows: int, duplicates: int, failures: list<array{fila: int, mensaje: string}>}
     */
    public function importar(
        string $path,
        ?int $userId = null,
        ?string $extension = null,
        ?NominaVisibility $visibilidad = null,
    ): array {
        if (! is_readable($path)) {
            throw new \InvalidArgumentException('No se puede leer el archivo subido.');
        }

        $spreadsheet = $this->leerArchivo($path, $extension);
        $sheet = $spreadsheet->getActiveSheet();
        $headers = $this->readHeaders($sheet);

        foreach (['FECHA', 'CEDULA', 'ENTRADA1', 'SALIDA1'] as $requerido) {
            if (! array_key_exists($requerido, $headers)) {
                throw new \RuntimeException("Falta la columna obligatoria \"{$requerido}\" en la fila 1.");
            }
        }

        $maxRows = (int) config('nomina.import_max_rows', 1000);
        $maxRow = (int) $sheet->getHighestRow();

        $filas = [];
        $vistas = [];
        $emptyRows = 0;
        $failures = [];

        for ($row = 2; $row <= $maxRow; $row++) {
            $data = $this->readRow($sheet, $row, $headers);

            if ($this->rowIsEmpty($data)) {
                $emptyRows++;

                continue;
            }

            if (count($filas) >= $maxRows) {
                $failures[] = ['fila' => $row, 'mensaje' => "Se alcanzó el máximo de {$maxRows} filas; el resto se omitió."];

                break;
            }

            $errores = [];
            $fecha = $this->parseFecha($data['FECHA'] ?? null);
            $cedula = $this->parseCedula($data['CEDULA'] ?? null);

            if ($fecha === null) {
                $errores[] = 'Fecha inválida (use DD/MM/AAAA o AAAA-MM-DD).';
            }

            if ($cedula === '') {
                $errores[] = 'Cédula vacía.';
            }

            $turnos = [];

            foreach ([1 => ['ENTRADA1', 'SALIDA1'], 2 => ['ENTRADA2', 'SALIDA2']] as $orden => $campos) {
                $entrada = $this->parseHora($data[$campos[0]] ?? null);
                $salida = $this->parseHora($data[$campos[1]] ?? null);

                if ($entrada === '' && $salida === '') {
                    if ($orden === 1) {
                        $errores[] = 'El primer turno es obligatorio.';
                    }

                    continue;
                }

                if ($entrada === '' || $salida === '') {
                    $errores[] = "El turno {$orden} debe tener entrada y salida.";

                    continue;
                }

                foreach ($this->validador->validarTurno($entrada, $salida) as $error) {
                    $errores[] = "Turno {$orden}: {$error}";
                }

                $turnos[] = ['orden' => $orden, 'entrada' => $entrada, 'salida' => $salida];
            }

            if ($fecha !== null && count($turnos) === 2) {
                $paraValidar = array_map(
                    fn (array $turno): TurnoNomina => new TurnoNomina(
                        $fecha,
                        $turno['entrada'],
                        $turno['salida'],
                        $turno['orden'],
                    ),
                    $turnos,
                );

                foreach ($this->validador->validarDia($paraValidar) as $error) {
                    $errores[] = $error;
                }
            }

            if ($errores !== []) {
                $failures[] = ['fila' => $row, 'mensaje' => implode(' ', $errores)];

                continue;
            }

            $clave = $cedula.'|'.$fecha;
            $vistas[$clave] = ($vistas[$clave] ?? 0) + 1;

            $filas[$clave] = [
                'fila' => $row,
                'fecha' => $fecha,
                'cedula' => $cedula,
                'turnos' => $turnos,
            ];
        }

        if ($filas === []) {
            return [
                'dias' => 0,
                'turnos' => 0,
                'skipped' => count($failures),
                'empty_rows' => $emptyRows,
                'duplicates' => 0,
                'failures' => $failures,
            ];
        }

        // Filas repetidas para la misma cédula y fecha: gana la última.
        $duplicadas = array_sum(array_map(static fn (int $total): int => $total - 1, $vistas));

        // La importación solo resuelve cédulas del área del usuario: las demás
        // se reportan como no registradas en vez de exponerlas.
        $consultaEmpleados = Empleado::query();
        $consultaEmpleados = $visibilidad !== null
            ? $visibilidad->empleados($consultaEmpleados)
            : $consultaEmpleados;

        $empleados = $consultaEmpleados
            ->whereIn('cedula', array_values(array_unique(array_column($filas, 'cedula'))))
            ->get()
            ->keyBy(fn (Empleado $empleado): string => (string) $empleado->cedula);

        $dias = 0;
        $turnosGuardados = 0;
        $skipped = count($failures);

        DB::transaction(function () use ($filas, $empleados, $userId, &$dias, &$turnosGuardados, &$skipped, &$failures): void {
            foreach ($filas as $fila) {
                $empleado = $empleados->get($fila['cedula']);

                if (! $empleado instanceof Empleado) {
                    $failures[] = ['fila' => $fila['fila'], 'mensaje' => "La cédula {$fila['cedula']} no está registrada en su área."];
                    $skipped++;

                    continue;
                }

                if (! $empleado->activo) {
                    $failures[] = ['fila' => $fila['fila'], 'mensaje' => "El empleado {$fila['cedula']} está inactivo."];
                    $skipped++;

                    continue;
                }

                Turno::query()
                    ->where('empleado_id', $empleado->id)
                    ->whereDate('fecha', $fila['fecha'])
                    ->delete();

                foreach ($fila['turnos'] as $turno) {
                    Turno::query()->create([
                        'empleado_id' => $empleado->id,
                        'fecha' => $fila['fecha'],
                        'orden' => $turno['orden'],
                        'entrada' => $turno['entrada'],
                        'salida' => $turno['salida'],
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);

                    $turnosGuardados++;
                }

                $dias++;
            }
        });

        return [
            'dias' => $dias,
            'turnos' => $turnosGuardados,
            'skipped' => $skipped,
            'empty_rows' => $emptyRows,
            'duplicates' => $duplicadas,
            'failures' => $failures,
        ];
    }

    private function leerArchivo(string $path, ?string $extension): Spreadsheet
    {
        $extension = mb_strtolower((string) $extension);

        if (in_array($extension, ['csv', 'txt'], true)) {
            $reader = IOFactory::createReader('Csv');
            $reader->setInputEncoding('UTF-8');
            $reader->setDelimiter($this->detectarDelimitador($path));

            return $reader->load($path);
        }

        if ($extension === 'xls') {
            return IOFactory::createReader('Xls')->load($path);
        }

        if ($extension === 'xlsx') {
            return IOFactory::createReader('Xlsx')->load($path);
        }

        return IOFactory::createReaderForFile($path)->load($path);
    }

    private function detectarDelimitador(string $path): string
    {
        $linea = '';

        $handle = fopen($path, 'rb');

        if ($handle !== false) {
            $linea = (string) fgets($handle);
            fclose($handle);
        }

        $puntoYComa = substr_count($linea, ';');
        $coma = substr_count($linea, ',');

        return $puntoYComa > $coma ? ';' : ',';
    }

    /**
     * @return array<string, int>
     */
    private function readHeaders(Worksheet $sheet): array
    {
        $headers = [];
        $maxCol = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        for ($col = 1; $col <= $maxCol; $col++) {
            $key = mb_strtoupper(trim((string) SpreadsheetCellReader::stringValue($sheet, $col, 1)), 'UTF-8');

            if ($key !== '') {
                $headers[$key] = $col;
            }
        }

        return $headers;
    }

    /**
     * @param  array<string, int>  $headers
     * @return array<string, mixed>
     */
    private function readRow(Worksheet $sheet, int $row, array $headers): array
    {
        $data = [];

        foreach ($headers as $key => $col) {
            $data[$key] = SpreadsheetCellReader::value($sheet, $col, $row);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function rowIsEmpty(array $data): bool
    {
        foreach ($data as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parseFecha(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_int($value) || is_float($value)) {
            if ($value < 30000 || $value > 80000) {
                return null;
            }

            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        $texto = trim((string) ($value ?? ''));

        if ($texto === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $formato) {
            $fecha = \DateTimeImmutable::createFromFormat($formato, $texto);

            if ($fecha instanceof \DateTimeImmutable && $fecha->format($formato) === $texto) {
                return $fecha->format('Y-m-d');
            }
        }

        $timestamp = strtotime($texto);

        return $timestamp === false ? null : CarbonImmutable::createFromTimestamp($timestamp)->toDateString();
    }

    private function parseCedula(mixed $value): string
    {
        if (is_float($value) && floor($value) === $value) {
            return number_format($value, 0, '', '');
        }

        return trim((string) ($value ?? ''));
    }

    private function parseHora(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            if ($value >= 0 && $value < 1) {
                $minutos = (int) round(((float) $value) * 24 * 60);

                return sprintf('%02d:%02d', intdiv($minutos, 60) % 24, $minutos % 60);
            }

            return '';
        }

        $texto = trim((string) ($value ?? ''));

        if ($texto === '') {
            return '';
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $texto, $partes) !== 1) {
            return '';
        }

        $hora = (int) $partes[1];
        $minuto = (int) $partes[2];

        if ($hora > 23 || $minuto > 59) {
            return '';
        }

        return sprintf('%02d:%02d', $hora, $minuto);
    }
}
