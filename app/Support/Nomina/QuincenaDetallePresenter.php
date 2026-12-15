<?php

namespace App\Support\Nomina;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Services\Nomina\Dto\LiquidacionResultado;
use Carbon\CarbonImmutable;

/**
 * Normaliza el detalle de una quincena para pintarlo con una sola plantilla.
 *
 * La calculadora entrega un `LiquidacionResultado` en vivo y el histórico
 * entrega el `detalle_json` guardado; ambos se convierten a la misma forma
 * para que la tarjeta de quincena (Blade) no se duplique ni diverja.
 */
final class QuincenaDetallePresenter
{
    /**
     * Detalle a partir del resultado recién calculado.
     *
     * @return array<string, mixed>
     */
    public static function desdeResultado(LiquidacionResultado $resultado): array
    {
        return self::desdeArray($resultado->toArray());
    }

    /**
     * Detalle a partir del JSON persistido en `nomina_liquidaciones.detalle_json`.
     *
     * Tolera registros incompletos: cada bloque ausente se rellena con ceros
     * para que la vista siempre reciba la misma estructura.
     *
     * @param  array<string, mixed>  $detalle
     * @return array<string, mixed>
     */
    public static function desdeArray(array $detalle): array
    {
        $anio = (int) ($detalle['anio'] ?? now()->year);
        $mes = (int) ($detalle['mes'] ?? now()->month);
        $quincena = Quincena::tryFrom((int) ($detalle['quincena'] ?? 1)) ?? Quincena::Primera;
        $modo = ModoCalculo::tryFrom((string) ($detalle['modo'] ?? '')) ?? ModoCalculo::Exacto;

        $mesNombre = $mes >= 1 && $mes <= 12
            ? ucfirst(CarbonImmutable::create($anio, $mes, 1)->locale('es')->monthName)
            : '';

        $valores = is_array($detalle['valores'] ?? null) ? $detalle['valores'] : [];
        $sumatoria = is_array($detalle['sumatoria'] ?? null) ? $detalle['sumatoria'] : [];
        $empleado = is_array($detalle['empleado'] ?? null) ? $detalle['empleado'] : [];

        return [
            'anio' => $anio,
            'mes' => $mes,
            'mes_nombre' => $mesNombre,
            'quincena' => $quincena->value,
            'quincena_label' => (string) ($detalle['quincena_label'] ?? $quincena->label()),
            'modo' => $modo,
            'modo_label' => $modo->label(),
            'area_key' => $detalle['area_key'] ?? null,
            'empleado' => [
                'nombre' => (string) ($empleado['nombre'] ?? ''),
                'cedula' => (string) ($empleado['cedula'] ?? ''),
            ],
            'valores' => [
                'salario_base' => (int) ($valores['salario_base'] ?? 0),
                'salario_quincena' => (int) ($valores['salario_quincena'] ?? 0),
                'valor_hora' => (string) ($valores['valor_hora'] ?? '0'),
                'total_recargos' => (int) ($valores['total_recargos'] ?? 0),
                'total_extras' => (int) ($valores['total_extras'] ?? 0),
                't_dev' => (int) ($valores['t_dev'] ?? 0),
                'auxilio' => (int) ($valores['auxilio'] ?? 0),
                'tvf' => (int) ($valores['tvf'] ?? 0),
                'dias_novedad' => (int) ($valores['dias_novedad'] ?? 0),
                'dias_novedad_salario' => (int) ($valores['dias_novedad_salario'] ?? 0),
                'ibc' => (int) ($valores['ibc'] ?? 0),
                'salud' => (int) ($valores['salud'] ?? 0),
                'pension' => (int) ($valores['pension'] ?? 0),
                'otras_deducciones' => (int) ($valores['otras_deducciones'] ?? 0),
                'neto' => (int) ($valores['neto'] ?? 0),
            ],
            'dias' => self::dias($detalle['dias'] ?? []),
            'sumatoria' => [
                'horas_total' => (string) ($sumatoria['horas_total'] ?? '0'),
                'horas_basicas' => (string) ($sumatoria['horas_basicas'] ?? '0'),
                'horas_recargos' => (string) ($sumatoria['horas_recargos'] ?? '0'),
                'horas_extras' => (string) ($sumatoria['horas_extras'] ?? '0'),
            ],
            'advertencias' => array_values(array_filter(
                (array) ($detalle['advertencias'] ?? []),
                static fn (mixed $aviso): bool => is_string($aviso) && trim($aviso) !== '',
            )),
        ];
    }

    /**
     * Días con la forma mínima que consume la tabla de detalle.
     *
     * @return list<array<string, mixed>>
     */
    private static function dias(mixed $dias): array
    {
        if (! is_array($dias)) {
            return [];
        }

        $normalizados = [];

        foreach ($dias as $dia) {
            if (! is_array($dia)) {
                continue;
            }

            $categorias = is_array($dia['categorias'] ?? null) ? $dia['categorias'] : [];

            $normalizados[] = [
                'fecha' => (string) ($dia['fecha'] ?? ''),
                'turnos' => array_values((array) ($dia['turnos'] ?? [])),
                'novedades' => array_values((array) ($dia['novedades'] ?? [])),
                'es_festivo' => (bool) ($dia['es_festivo'] ?? false),
                'es_descanso' => (bool) ($dia['es_descanso'] ?? false),
                'horas_basicas' => (string) ($dia['horas_basicas'] ?? '0'),
                'horas_trabajadas' => (string) ($dia['horas_trabajadas'] ?? '0'),
                'categorias' => [
                    'rn' => (string) ($categorias['rn']['horas'] ?? '0'),
                    'rfd' => (string) ($categorias['rfd']['horas'] ?? '0'),
                    'rfn' => (string) ($categorias['rfn']['horas'] ?? '0'),
                    'hed' => (string) ($categorias['hed']['horas'] ?? '0'),
                    'hen' => (string) ($categorias['hen']['horas'] ?? '0'),
                    'hefd' => (string) ($categorias['hefd']['horas'] ?? '0'),
                    'hefn' => (string) ($categorias['hefn']['horas'] ?? '0'),
                ],
            ];
        }

        return $normalizados;
    }
}
