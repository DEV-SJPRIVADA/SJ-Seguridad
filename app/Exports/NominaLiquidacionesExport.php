<?php

namespace App\Exports;

use App\Enums\Nomina\ModoCalculo;
use App\Models\Nomina\Liquidacion;
use App\Support\Nomina\Horas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export de liquidaciones de nómina.
 *
 * Hoja «Liquidaciones»: resumen por quincena.
 * Hoja «Detalle días»: horas por día y categoría.
 * Hoja «Segmentos»: clasificación minuto a minuto que explica el cálculo.
 */
class NominaLiquidacionesExport extends BaseExport
{
    /**
     * @param  Builder<Liquidacion>  $query
     */
    public function __construct(
        protected Builder $query,
        string $fileName = 'nomina_liquidaciones.xlsx',
        string $title = 'Liquidaciones de nómina',
        protected int $chunkSize = 500,
    ) {
        parent::__construct(collect(), [], $fileName, $title);
    }

    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $resumen = $spreadsheet->getActiveSheet();
        $resumen->setTitle('Liquidaciones');

        $detalle = $spreadsheet->createSheet();
        $detalle->setTitle('Detalle días');

        $segmentos = $spreadsheet->createSheet();
        $segmentos->setTitle('Segmentos');

        $columnasResumen = [
            ['key' => fn (Liquidacion $l): string => (string) $l->empleado?->cedula, 'label' => 'Cédula'],
            ['key' => fn (Liquidacion $l): string => (string) $l->empleado?->nombre, 'label' => 'Empleado'],
            ['key' => fn (Liquidacion $l): string => sprintf('%04d-%02d', $l->anio, $l->mes), 'label' => 'Periodo'],
            ['key' => fn (Liquidacion $l): string => 'Q'.$l->quincena, 'label' => 'Quincena'],
            ['key' => fn (Liquidacion $l): string => (string) $l->modo_calculo, 'label' => 'Modo'],
            ['key' => fn (Liquidacion $l): string => (string) ($l->area_key ?? ''), 'label' => 'Área'],
            ['key' => fn (Liquidacion $l): string => (string) ($l->programacion_nombre ?? ''), 'label' => 'Programación'],
            ['key' => fn (Liquidacion $l): int => $l->salario_base, 'label' => 'Salario base'],
            ['key' => fn (Liquidacion $l): int => $l->salario_quincena, 'label' => 'Salario quincena'],
            ['key' => fn (Liquidacion $l): int => $l->total_recargos, 'label' => 'Recargos'],
            ['key' => fn (Liquidacion $l): int => $l->total_extras, 'label' => 'Horas extras'],
            ['key' => fn (Liquidacion $l): int => $l->t_dev, 'label' => 'T-DEV'],
            ['key' => fn (Liquidacion $l): int => $l->auxilio, 'label' => 'Auxilio transporte'],
            ['key' => fn (Liquidacion $l): int => $l->tvf, 'label' => 'TVF'],
            ['key' => fn (Liquidacion $l): int => $l->dias_novedad, 'label' => 'Días novedad'],
            ['key' => fn (Liquidacion $l): int => $l->ibc, 'label' => 'IBC'],
            ['key' => fn (Liquidacion $l): int => $l->salud, 'label' => 'Salud'],
            ['key' => fn (Liquidacion $l): int => $l->pension, 'label' => 'Pensión'],
            ['key' => fn (Liquidacion $l): int => $l->otras_deducciones, 'label' => 'Otras deducciones'],
            ['key' => fn (Liquidacion $l): int => $l->neto, 'label' => 'Neto'],
            ['key' => fn (Liquidacion $l): string => $l->calculado_at?->format('Y-m-d H:i') ?? '', 'label' => 'Calculado'],
        ];

        /** @var list<array<string, mixed>> $filasResumen */
        $filasResumen = [];
        /** @var list<array<string, mixed>> $filasDetalle */
        $filasDetalle = [];
        /** @var list<array<string, mixed>> $filasSegmentos */
        $filasSegmentos = [];

        $model = $this->query->getModel();
        $chunkQuery = clone $this->query;
        $chunkQuery->with('empleado');
        $chunkQuery->reorder();

        $chunkQuery->chunkById(
            $this->chunkSize,
            function (Collection $records) use (&$filasResumen, &$filasDetalle, &$filasSegmentos): void {
                foreach ($records as $liquidacion) {
                    $filasResumen[] = $liquidacion;

                    $modo = ModoCalculo::tryFrom((string) $liquidacion->modo_calculo) ?? ModoCalculo::Exacto;
                    $periodo = sprintf('%04d-%02d Q%d', $liquidacion->anio, $liquidacion->mes, $liquidacion->quincena);

                    foreach ((array) ($liquidacion->detalle_json['dias'] ?? []) as $dia) {
                        if (! is_array($dia)) {
                            continue;
                        }

                        $filasDetalle[] = [
                            'periodo' => $periodo,
                            'cedula' => (string) $liquidacion->empleado?->cedula,
                            'empleado' => (string) $liquidacion->empleado?->nombre,
                            'fecha' => (string) ($dia['fecha'] ?? ''),
                            'turnos' => implode(', ', (array) ($dia['turnos'] ?? [])),
                            'novedades' => implode(', ', (array) ($dia['novedades'] ?? [])),
                            'basica' => (string) ($dia['horas_basicas'] ?? ''),
                            'rn' => (string) ($dia['categorias']['rn']['horas'] ?? ''),
                            'rfd' => (string) ($dia['categorias']['rfd']['horas'] ?? ''),
                            'rfn' => (string) ($dia['categorias']['rfn']['horas'] ?? ''),
                            'hed' => (string) ($dia['categorias']['hed']['horas'] ?? ''),
                            'hen' => (string) ($dia['categorias']['hen']['horas'] ?? ''),
                            'hefd' => (string) ($dia['categorias']['hefd']['horas'] ?? ''),
                            'hefn' => (string) ($dia['categorias']['hefn']['horas'] ?? ''),
                            'total' => (string) ($dia['horas_trabajadas'] ?? ''),
                        ];

                        foreach ((array) ($dia['segmentos'] ?? []) as $segmento) {
                            if (! is_array($segmento)) {
                                continue;
                            }

                            $filasSegmentos[] = [
                                'periodo' => $periodo,
                                'cedula' => (string) $liquidacion->empleado?->cedula,
                                'fecha' => (string) ($dia['fecha'] ?? ''),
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
            },
            $model->getQualifiedKeyName(),
            $model->getKeyName(),
        );

        (new BaseExport(collect($filasResumen), $columnasResumen, $this->fileName, $this->title))->writeTo($resumen);

        (new BaseExport(collect($filasDetalle), [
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
        ], $this->fileName, 'Detalle días'))->writeTo($detalle);

        (new BaseExport(collect($filasSegmentos), [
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
        ], $this->fileName, 'Segmentos'))->writeTo($segmentos);

        return $this->streamSpreadsheet($spreadsheet);
    }
}
