<?php

namespace App\Exports;

use App\Enums\Nomina\ModoCalculo;
use App\Services\Nomina\Dto\LiquidacionResultado;
use App\Services\Nomina\Dto\ResultadoMes;
use App\Support\Nomina\Horas;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export del cálculo en vivo de la calculadora.
 *
 * Mismo formato que el export del histórico: hoja «Resumen» por quincena,
 * «Detalle días» con horas por categoría y «Segmentos» con la clasificación
 * minuto a minuto que explica el resultado. Acepta uno o varios empleados,
 * así sirve igual para un cálculo individual y para una programación.
 */
class NominaCalculoExport extends BaseExport
{
    /**
     * @param  list<ResultadoMes>  $resultados
     * @param  array{tipo_liquidacion?:string, programacion?:string|null, area_key?:string|null}  $contexto
     */
    public function __construct(
        protected array $resultados,
        string $fileName = 'nomina_calculo.xlsx',
        string $title = 'Cálculo de nómina',
        protected array $contexto = [],
    ) {
        parent::__construct(collect(), [], $fileName, $title);
    }

    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;

        $resumen = $spreadsheet->getActiveSheet();
        $resumen->setTitle('Resumen');

        $detalle = $spreadsheet->createSheet();
        $detalle->setTitle('Detalle días');

        $segmentos = $spreadsheet->createSheet();
        $segmentos->setTitle('Segmentos');

        $quincenas = $this->quincenas();

        (new BaseExport(collect($quincenas), $this->columnasResumen(), $this->fileName, $this->title))
            ->writeTo($resumen);

        (new BaseExport(collect($this->filasDetalle($quincenas)), $this->columnasDetalle(), $this->fileName, 'Detalle días'))
            ->writeTo($detalle);

        (new BaseExport(collect($this->filasSegmentos($quincenas)), $this->columnasSegmentos(), $this->fileName, 'Segmentos'))
            ->writeTo($segmentos);

        return $this->streamSpreadsheet($spreadsheet);
    }

    /**
     * Todas las quincenas de todos los empleados del cálculo.
     *
     * @return list<LiquidacionResultado>
     */
    private function quincenas(): array
    {
        $quincenas = [];

        foreach ($this->resultados as $resultado) {
            $quincenas[] = $resultado->primera;
            $quincenas[] = $resultado->segunda;
        }

        return $quincenas;
    }

    /**
     * @return list<array{key: \Closure, label: string}>
     */
    private function columnasResumen(): array
    {
        return [
            ['key' => fn (LiquidacionResultado $q): string => (string) $q->empleado->cedula, 'label' => 'Cédula'],
            ['key' => fn (LiquidacionResultado $q): string => (string) $q->empleado->nombre, 'label' => 'Empleado'],
            ['key' => fn (LiquidacionResultado $q): string => sprintf('%04d-%02d', $q->anio, $q->mes), 'label' => 'Periodo'],
            ['key' => fn (LiquidacionResultado $q): string => 'Q'.$q->quincena->value, 'label' => 'Quincena'],
            ['key' => fn (LiquidacionResultado $q): string => $q->modo->label(), 'label' => 'Modo'],
            ['key' => fn (LiquidacionResultado $q): string => (string) ($q->areaKey ?? ''), 'label' => 'Área'],
            ['key' => fn (LiquidacionResultado $q): string => (string) ($this->contexto['programacion'] ?? ''), 'label' => 'Programación'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->salarioBase, 'label' => 'Salario base'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->salarioQuincena, 'label' => 'Salario quincena'],
            ['key' => fn (LiquidacionResultado $q): string => (string) $q->valores->valorHora, 'label' => 'Valor hora'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->totalRecargos, 'label' => 'Recargos'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->totalExtras, 'label' => 'Horas extras'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->tDev, 'label' => 'T-DEV'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->auxilio, 'label' => 'Auxilio transporte'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->tvf, 'label' => 'TVF'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->diasNovedad, 'label' => 'Días novedad'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->diasNovedadSalario, 'label' => 'Días sin salario'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->ibc, 'label' => 'IBC'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->salud, 'label' => 'Salud'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->pension, 'label' => 'Pensión'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->otrasDeducciones, 'label' => 'Otras deducciones'],
            ['key' => fn (LiquidacionResultado $q): int => $q->valores->neto, 'label' => 'Neto'],
            ['key' => fn (LiquidacionResultado $q): string => implode(' | ', $q->advertencias), 'label' => 'Advertencias'],
        ];
    }

    /**
     * @param  list<LiquidacionResultado>  $quincenas
     * @return list<array<string, mixed>>
     */
    private function filasDetalle(array $quincenas): array
    {
        $filas = [];

        foreach ($quincenas as $quincena) {
            $periodo = sprintf('%04d-%02d Q%d', $quincena->anio, $quincena->mes, $quincena->quincena->value);

            foreach ($quincena->toArray()['dias'] as $registro) {
                $filas[] = [
                    'periodo' => $periodo,
                    'cedula' => (string) $quincena->empleado->cedula,
                    'empleado' => (string) $quincena->empleado->nombre,
                    'fecha' => (string) ($registro['fecha'] ?? ''),
                    'turnos' => implode(', ', (array) ($registro['turnos'] ?? [])),
                    'novedades' => implode(', ', (array) ($registro['novedades'] ?? [])),
                    'basica' => (string) ($registro['horas_basicas'] ?? ''),
                    'rn' => (string) ($registro['categorias']['rn']['horas'] ?? ''),
                    'rfd' => (string) ($registro['categorias']['rfd']['horas'] ?? ''),
                    'rfn' => (string) ($registro['categorias']['rfn']['horas'] ?? ''),
                    'hed' => (string) ($registro['categorias']['hed']['horas'] ?? ''),
                    'hen' => (string) ($registro['categorias']['hen']['horas'] ?? ''),
                    'hefd' => (string) ($registro['categorias']['hefd']['horas'] ?? ''),
                    'hefn' => (string) ($registro['categorias']['hefn']['horas'] ?? ''),
                    'total' => (string) ($registro['horas_trabajadas'] ?? ''),
                ];
            }
        }

        return $filas;
    }

    /**
     * @param  list<LiquidacionResultado>  $quincenas
     * @return list<array<string, mixed>>
     */
    private function filasSegmentos(array $quincenas): array
    {
        $filas = [];

        foreach ($quincenas as $quincena) {
            $periodo = sprintf('%04d-%02d Q%d', $quincena->anio, $quincena->mes, $quincena->quincena->value);
            $modo = $quincena->modo instanceof ModoCalculo ? $quincena->modo : ModoCalculo::Exacto;

            foreach ($quincena->toArray()['dias'] as $registro) {
                foreach ((array) ($registro['segmentos'] ?? []) as $segmento) {
                    if (! is_array($segmento)) {
                        continue;
                    }

                    $filas[] = [
                        'periodo' => $periodo,
                        'cedula' => (string) $quincena->empleado->cedula,
                        'fecha' => (string) ($registro['fecha'] ?? ''),
                        'inicio' => (string) ($segmento['inicio'] ?? ''),
                        'fin' => (string) ($segmento['fin'] ?? ''),
                        'minutos' => (int) ($segmento['minutos'] ?? 0),
                        'horas' => Horas::formatear((int) ($segmento['minutos'] ?? 0), $modo),
                        'categoria' => (string) ($segmento['categoria_label'] ?? '—'),
                        'base' => ! empty($segmento['es_base']) ? 'Sí' : 'No',
                        'extra' => ! empty($segmento['es_extra']) ? 'Sí' : 'No',
                    ];
                }
            }
        }

        return $filas;
    }

    /**
     * @return list<array{key: \Closure, label: string}>
     */
    private function columnasDetalle(): array
    {
        return [
            ['key' => fn (array $f): string => (string) $f['periodo'], 'label' => 'Periodo'],
            ['key' => fn (array $f): string => (string) $f['cedula'], 'label' => 'Cédula'],
            ['key' => fn (array $f): string => (string) $f['empleado'], 'label' => 'Empleado'],
            ['key' => fn (array $f): string => (string) $f['fecha'], 'label' => 'Fecha'],
            ['key' => fn (array $f): string => (string) $f['turnos'], 'label' => 'Turnos'],
            ['key' => fn (array $f): string => (string) $f['novedades'], 'label' => 'Novedades'],
            ['key' => fn (array $f): string => (string) $f['basica'], 'label' => 'Básica'],
            ['key' => fn (array $f): string => (string) $f['rn'], 'label' => 'RN'],
            ['key' => fn (array $f): string => (string) $f['rfd'], 'label' => 'RFD'],
            ['key' => fn (array $f): string => (string) $f['rfn'], 'label' => 'RFN'],
            ['key' => fn (array $f): string => (string) $f['hed'], 'label' => 'HED'],
            ['key' => fn (array $f): string => (string) $f['hen'], 'label' => 'HEN'],
            ['key' => fn (array $f): string => (string) $f['hefd'], 'label' => 'HEFD'],
            ['key' => fn (array $f): string => (string) $f['hefn'], 'label' => 'HEFN'],
            ['key' => fn (array $f): string => (string) $f['total'], 'label' => 'Total trabajado'],
        ];
    }

    /**
     * @return list<array{key: \Closure, label: string}>
     */
    private function columnasSegmentos(): array
    {
        return [
            ['key' => fn (array $f): string => (string) $f['periodo'], 'label' => 'Periodo'],
            ['key' => fn (array $f): string => (string) $f['cedula'], 'label' => 'Cédula'],
            ['key' => fn (array $f): string => (string) $f['fecha'], 'label' => 'Fecha'],
            ['key' => fn (array $f): string => (string) $f['inicio'], 'label' => 'Inicio'],
            ['key' => fn (array $f): string => (string) $f['fin'], 'label' => 'Fin'],
            ['key' => fn (array $f): int => (int) $f['minutos'], 'label' => 'Minutos'],
            ['key' => fn (array $f): string => (string) $f['horas'], 'label' => 'Horas'],
            ['key' => fn (array $f): string => (string) $f['categoria'], 'label' => 'Categoría'],
            ['key' => fn (array $f): string => (string) $f['base'], 'label' => 'Base'],
            ['key' => fn (array $f): string => (string) $f['extra'], 'label' => 'Extra'],
        ];
    }
}
