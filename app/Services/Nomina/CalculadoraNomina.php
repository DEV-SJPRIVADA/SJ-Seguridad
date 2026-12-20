<?php

namespace App\Services\Nomina;

use App\Enums\Nomina\CategoriaHora;
use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Services\Nomina\Dto\BloqueCalendario;
use App\Services\Nomina\Dto\BloqueLiquidado;
use App\Services\Nomina\Dto\DiaLiquidado;
use App\Services\Nomina\Dto\LiquidacionInput;
use App\Services\Nomina\Dto\LiquidacionResultado;
use App\Services\Nomina\Dto\NovedadNomina;
use App\Services\Nomina\Dto\ParametrosNomina;
use App\Services\Nomina\Dto\ResumenCategorias;
use App\Services\Nomina\Dto\SegmentoDia;
use App\Services\Nomina\Dto\TurnoNomina;
use App\Support\Nomina\Horas;

/**
 * Motor de cálculo puro de una quincena.
 *
 * No consulta base de datos ni sesión: recibe todo en `LiquidacionInput` y
 * devuelve un `LiquidacionResultado`. La unidad de trabajo interna es el
 * minuto; en modo compatible se convierte a décimas de hora por día y
 * categoría antes de valorar.
 *
 * Reglas implementadas:
 *  - Cada bloque tiene su propio presupuesto de base: A (semana 1) y B
 *    (semana 2) en Q1, C y D en Q2. La base se llena cronológicamente dentro
 *    del bloque y lo que excede su presupuesto es hora extra. Una semana no
 *    hereda horas de la otra.
 *  - Los días 15, 30 y 31 son bloques sueltos con su propia base diaria.
 *  - Un turno que cruza medianoche pertenece al bloque de su fecha de inicio,
 *    pero cada minuto clasifica festivo y nocturno con su fecha y hora reales.
 *  - Festivo = domingo o fecha registrada en `nomina_festivos`.
 *  - Una novedad con `afecta_base_horas` excluye su día del cómputo y libera
 *    su parte de la base del bloque al que pertenece, para que ese tiempo no
 *    se convierta en hora extra.
 */
final class CalculadoraNomina
{
    private ModoCalculo $modo;

    /** @var array<string, ParametrosNomina> */
    private array $parametrosPorFecha = [];

    /** @var list<string> */
    private array $parametrosOrdenados = [];

    /** @var array<string, string> */
    private array $festivos = [];

    private CalendarioQuincena $calendario;

    /** @var array<string, true> */
    private array $fechasSinParametros = [];

    public function calcular(LiquidacionInput $input): LiquidacionResultado
    {
        $this->modo = $input->modo;
        $this->festivos = $input->festivos;
        $this->parametrosPorFecha = $input->parametrosPorFecha;
        $this->parametrosOrdenados = array_keys($this->parametrosPorFecha);
        sort($this->parametrosOrdenados);
        $this->fechasSinParametros = [];

        $this->calendario = new CalendarioQuincena(
            $input->anio,
            $input->mes,
            $input->quincena,
            $input->parametrosPorFecha,
        );

        $turnosPorFecha = $this->agruparTurnos($input->turnos);
        $novedadesPorFecha = $this->agruparNovedades($input);
        $efectosNovedad = $this->efectosNovedad($novedadesPorFecha, $turnosPorFecha);

        /** @var array<string, array{base:int, cats:array<string,int>, segments:list<SegmentoDia>}> $buckets */
        $buckets = [];

        foreach ($this->calendario->dias() as $fecha) {
            $buckets[$fecha] = [
                'base' => 0,
                'cats' => array_fill_keys($this->categorias(), 0),
                'segments' => [],
            ];
        }

        $presupuestos = $this->presupuestosPorBloque($efectosNovedad);

        $this->procesarBloques($buckets, $turnosPorFecha, $presupuestos, $efectosNovedad);

        $dias = [];
        $sumatoria = new ResumenCategorias($this->modo);

        foreach ($this->calendario->dias() as $fecha) {
            $bucket = $buckets[$fecha];
            $novedades = $novedadesPorFecha[$fecha] ?? [];

            $dia = new DiaLiquidado(
                fecha: $fecha,
                esDomingo: $this->calendario->esDomingo($fecha),
                esFestivo: $this->calendario->esFestivo($fecha, $this->festivos),
                // Descanso: el día no tiene turnos registrados ni novedad. Antes
                // exigía ser festivo, así que los días Z entre semana nunca se
                // marcaban en la grilla.
                esDescanso: ! isset($efectosNovedad['excluidas'][$fecha]) && $novedades === []
                    && ($turnosPorFecha[$fecha] ?? []) === [],
                tieneNovedad: $novedades !== [],
                turnos: array_map(
                    static fn (TurnoNomina $turno): string => $turno->entrada.'-'.$turno->salida,
                    $turnosPorFecha[$fecha] ?? [],
                ),
                novedades: array_map(
                    static fn ($novedad): string => $novedad->tipoCodigo,
                    $novedades,
                ),
                segmentos: $bucket['segments'],
            );

            $dia->sumarBase(Horas::unidadesDesdeMinutos($bucket['base'], $this->modo));
            $dia->minutosTrabajados = isset($efectosNovedad['excluidas'][$fecha])
                ? 0
                : $this->minutosTrabajados($turnosPorFecha[$fecha] ?? []);

            foreach ($this->categoriasCategoria() as $categoria) {
                $dia->sumarCategoria(
                    $categoria,
                    Horas::unidadesDesdeMinutos($bucket['cats'][$categoria->value] ?? 0, $this->modo),
                );
            }

            $sumatoria->unidadesBasicas += $dia->unidadesBasicas;
            $sumatoria->unidadesTotal += $dia->totalTrabajado();

            foreach ($this->categoriasCategoria() as $categoria) {
                $sumatoria->sumarCategoria($categoria, $dia->categoria($categoria));
            }

            $dias[] = $dia;
        }

        // Los días anteriores a la vigencia del salario tampoco pagan salario base
        // ni auxilio, y se informan como advertencia para que el usuario los revise.
        $sinSalario = array_values(array_filter(
            $input->fechasSinSalario,
            fn (string $fecha): bool => in_array($fecha, $this->calendario->dias(), true),
        ));

        $diasNovedad = $efectosNovedad['diasAuxilio'] + count($sinSalario);
        $diasNovedadSalario = $efectosNovedad['diasSalario'] + count($sinSalario);

        $bloques = $this->construirBloques($dias);

        $liquidado = $sumatoria;

        $valores = (new ValoradorHoras)->valorar(
            resumen: $sumatoria,
            empleado: $input->empleado,
            parametros: $this->parametrosPara($this->calendario->dias()[0]),
            modo: $this->modo,
            tvf: $input->tvf,
            diasNovedad: $diasNovedad,
            diasNovedadSalario: $diasNovedadSalario,
            quincena: $input->quincena,
        );

        $advertencias = $input->advertencias;

        if ($sinSalario !== []) {
            $desde = $sinSalario[0];
            $cantidad = count($sinSalario);

            $advertencias[] = sprintf(
                'El salario no estaba vigente %s (%s): no se paga salario base en %s.',
                $cantidad === 1 ? 'el primer día del periodo' : "los primeros {$cantidad} días del periodo",
                $desde,
                $cantidad === 1 ? 'ese día' : 'esos días',
            );
        }

        foreach (array_keys($this->fechasSinParametros) as $fecha) {
            $advertencias[] = "Se usó el parámetro vigente más cercano para {$fecha}.";
        }

        return new LiquidacionResultado(
            anio: $input->anio,
            mes: $input->mes,
            quincena: $input->quincena,
            modo: $this->modo,
            empleado: $input->empleado,
            dias: $dias,
            bloques: $bloques,
            sumatoria: $sumatoria,
            liquidado: $liquidado,
            diasNovedad: $diasNovedad,
            valores: $valores,
            advertencias: $advertencias,
            parametrosSnapshot: $this->parametrosPara($this->calendario->dias()[0])->toArray(),
            areaKey: $input->areaKey,
            tipoUso: $input->tipoUso,
        );
    }

    /**
     * Presupuesto de base de cada bloque, en minutos.
     *
     * Cada semana usa su propia `horas_base_semana_N` y los días sueltos su
     * `horas_base_dia_suelto`. Las novedades que afectan la base descuentan
     * del bloque al que pertenece la fecha, no de una bolsa compartida.
     *
     * @param  array{base:array<string,int>, excluidas:array<string,true>, diasAuxilio:int, diasSalario:int}  $efectosNovedad
     * @return array<string, int>
     */
    private function presupuestosPorBloque(array $efectosNovedad): array
    {
        $presupuestos = [];

        foreach ($this->calendario->bloques() as $bloque) {
            $parametros = $this->parametrosPara($bloque->primerDia());

            $presupuestos[$bloque->codigo] = $bloque->esSemana
                ? $parametros->horasBaseSemana((int) $bloque->numeroSemana) * 60
                : $parametros->horasBaseDiaSuelto * 60;
        }

        foreach ($efectosNovedad['base'] as $fecha => $minutos) {
            $bloque = $this->calendario->bloqueDeFecha($fecha);

            if (! $bloque instanceof BloqueCalendario) {
                continue;
            }

            $presupuestos[$bloque->codigo] = max(0, ($presupuestos[$bloque->codigo] ?? 0) - $minutos);
        }

        return $presupuestos;
    }

    /**
     * @param  array<string, array{base:int, cats:array<string,int>, segments:list<SegmentoDia>}>  $buckets
     * @param  array<string, list<TurnoNomina>>  $turnosPorFecha
     * @param  array<string, int>  $presupuestos  Presupuesto de base por código de bloque
     * @param  array{base:array<string,int>, excluidas:array<string,true>, diasAuxilio:int, diasSalario:int}  $efectosNovedad
     */
    private function procesarBloques(array &$buckets, array $turnosPorFecha, array $presupuestos, array $efectosNovedad): void
    {
        foreach ($this->calendario->bloques() as $bloque) {
            $remaining = $presupuestos[$bloque->codigo] ?? 0;

            $this->procesarBloque($buckets, $bloque, $turnosPorFecha, $remaining, $efectosNovedad);
        }
    }

    /**
     * @param  array<string, array{base:int, cats:array<string,int>, segments:list<SegmentoDia>}>  $buckets
     * @param  array<string, list<TurnoNomina>>  $turnosPorFecha
     * @param  array{base:array<string,int>, excluidas:array<string,true>, diasAuxilio:int, diasSalario:int}  $efectosNovedad
     */
    private function procesarBloque(
        array &$buckets,
        BloqueCalendario $bloque,
        array $turnosPorFecha,
        int &$remaining,
        array $efectosNovedad,
    ): void {
        foreach ($bloque->dias as $fecha) {
            // Día cubierto por una novedad que afecta la base: no se trabajan
            // horas ni se generan recargos/extras ese día.
            if (isset($efectosNovedad['excluidas'][$fecha])) {
                continue;
            }

            foreach ($turnosPorFecha[$fecha] ?? [] as $turno) {
                $this->procesarTurno($buckets[$fecha], $turno, $remaining);
            }
        }
    }

    /**
     * @param  array{base:int, cats:array<string,int>, segments:list<SegmentoDia>}  $bucket
     */
    private function procesarTurno(array &$bucket, TurnoNomina $turno, int &$remaining): void
    {
        $inicio = $turno->inicio();
        $minutos = $turno->duracionMinutos();

        /** @var array<string, array{inicio:string, fin:string, minutos:int, categoria:CategoriaHora, base:bool, extra:bool, festivo:bool, nocturno:bool}> $abiertos */
        $abiertos = [];

        for ($indice = 0; $indice < $minutos; $indice++) {
            $momento = $inicio->modify("+{$indice} minutes");
            $fechaMinuto = $momento->format('Y-m-d');
            $hora = (int) $momento->format('G');

            $parametros = $this->parametrosPara($fechaMinuto);
            $esFestivo = $this->calendario->esFestivo($fechaMinuto, $this->festivos);
            $esNocturno = $parametros->esNocturno($hora);

            $esBase = $remaining > 0;

            if ($esBase) {
                $remaining--;
            }

            $categoria = $this->categoriaDeMinuto($esBase, $esFestivo, $esNocturno);

            if ($esBase) {
                $bucket['base']++;

                if ($categoria !== CategoriaHora::Basica) {
                    $bucket['cats'][$categoria->value]++;
                }
            } else {
                $bucket['cats'][$categoria->value]++;
            }

            $clave = ($esBase ? 'B' : 'E').'|'.$categoria->value.'|'.(int) $esFestivo.'|'.(int) $esNocturno;

            if (! isset($abiertos[$clave])) {
                $abiertos[$clave] = [
                    'inicio' => $momento->format('H:i'),
                    'fin' => $momento->modify('+1 minute')->format('H:i'),
                    'minutos' => 0,
                    'categoria' => $categoria,
                    'base' => $esBase,
                    'extra' => ! $esBase,
                    'festivo' => $esFestivo,
                    'nocturno' => $esNocturno,
                ];
            }

            $abiertos[$clave]['fin'] = $momento->modify('+1 minute')->format('H:i');
            $abiertos[$clave]['minutos']++;
        }

        foreach ($abiertos as $abierto) {
            $bucket['segments'][] = new SegmentoDia(
                inicio: $abierto['inicio'],
                fin: $abierto['fin'],
                minutos: $abierto['minutos'],
                categoria: $abierto['categoria'],
                esBase: $abierto['base'],
                esExtra: $abierto['extra'],
                esFestivo: $abierto['festivo'],
                esNocturno: $abierto['nocturno'],
            );
        }
    }

    private function categoriaDeMinuto(bool $esBase, bool $esFestivo, bool $esNocturno): CategoriaHora
    {
        if ($esBase) {
            if ($esFestivo) {
                return $esNocturno ? CategoriaHora::Rfn : CategoriaHora::Rfd;
            }

            return $esNocturno ? CategoriaHora::Rn : CategoriaHora::Basica;
        }

        if ($esFestivo) {
            return $esNocturno ? CategoriaHora::Hefn : CategoriaHora::Hefd;
        }

        return $esNocturno ? CategoriaHora::Hen : CategoriaHora::Hed;
    }

    /**
     * @param  list<DiaLiquidado>  $dias
     * @return list<BloqueLiquidado>
     */
    private function construirBloques(array $dias): array
    {
        $porFecha = [];

        foreach ($dias as $dia) {
            $porFecha[$dia->fecha] = $dia;
        }

        $bloques = [];

        foreach ($this->calendario->bloques() as $bloque) {
            $liquidado = new BloqueLiquidado(
                codigo: $bloque->codigo,
                etiqueta: $bloque->etiqueta,
                dias: $bloque->dias,
                objetivoUnidades: $this->calendario->baseBloqueUnidades($bloque, $this->modo),
                esSemana: $bloque->esSemana,
            );

            foreach ($bloque->dias as $fecha) {
                if (! isset($porFecha[$fecha])) {
                    continue;
                }

                $dia = $porFecha[$fecha];
                $liquidado->unidadesBasicas += $dia->unidadesBasicas;

                foreach ($this->categoriasCategoria() as $categoria) {
                    $liquidado->sumarCategoria($categoria, $dia->categoria($categoria));
                }
            }

            $bloques[] = $liquidado;
        }

        return $bloques;
    }

    /**
     * @param  list<TurnoNomina>  $turnos
     * @return array<string, list<TurnoNomina>>
     */
    private function agruparTurnos(array $turnos): array
    {
        $agrupados = [];

        foreach ($turnos as $turno) {
            $agrupados[$turno->fecha][] = $turno;
        }

        foreach ($agrupados as $fecha => $lista) {
            usort($lista, static fn (TurnoNomina $a, TurnoNomina $b): int => $a->inicio() <=> $b->inicio());
            $agrupados[$fecha] = $lista;
        }

        return $agrupados;
    }

    /**
     * @return array<string, list<NovedadNomina>>
     */
    private function agruparNovedades(LiquidacionInput $input): array
    {
        $agrupadas = [];

        foreach ($input->novedades as $novedad) {
            $agrupadas[$novedad->fecha][] = $novedad;
        }

        return $agrupadas;
    }

    /**
     * Efectos de las novedades sobre la base, el auxilio y el salario.
     *
     * Reglas (una novedad por día manda, sin importar cuántas tenga la fecha):
     *  - `descuentaAuxilio`: el día no paga auxilio de transporte.
     *  - `afectaBaseHoras`: el día no se trabaja. Sus turnos se excluyen del
     *    cálculo y su parte de la base semanal se descuenta del objetivo, para
     *    que ese tiempo lo pague la novedad y no se convierta en hora extra.
     *  - `afectaSalario`: el día no se paga como salario base de la quincena.
     *
     * @param  array<string, list<NovedadNomina>>  $novedadesPorFecha
     * @param  array<string, list<TurnoNomina>>  $turnosPorFecha
     * @return array{base:array<string,int>, excluidas:array<string,true>, diasAuxilio:int, diasSalario:int}
     */
    private function efectosNovedad(array $novedadesPorFecha, array $turnosPorFecha): array
    {
        $base = [];
        $excluidas = [];
        $diasAuxilio = [];
        $diasSalario = [];

        foreach ($novedadesPorFecha as $fecha => $novedades) {
            $afectaBase = false;
            $afectaSalario = false;

            foreach ($novedades as $novedad) {
                $afectaBase = $afectaBase || $novedad->afectaBaseHoras;
                $afectaSalario = $afectaSalario || $novedad->afectaSalario;

                if ($novedad->descuentaAuxilio) {
                    $diasAuxilio[$fecha] = true;
                }
            }

            if ($afectaSalario) {
                $diasSalario[$fecha] = true;
            }

            if (! $afectaBase) {
                continue;
            }

            $excluidas[$fecha] = true;
            $base[$fecha] = $this->baseDiariaMinutos($fecha);
        }

        return [
            'base' => $base,
            'excluidas' => $excluidas,
            'diasAuxilio' => count($diasAuxilio),
            'diasSalario' => count($diasSalario),
        ];
    }

    /**
     * Parte de la base semanal que corresponde a una fecha.
     *
     * En bloques de semana se reparte el objetivo del bloque entre sus días;
     * los días sueltos (15, 30 y 31) usan la base diaria configurada.
     */
    private function baseDiariaMinutos(string $fecha): int
    {
        $bloque = $this->calendario->bloqueDeFecha($fecha);

        if (! $bloque instanceof BloqueCalendario) {
            return 0;
        }

        $parametros = $this->parametrosPara($fecha);

        if (! $bloque->esSemana) {
            return $parametros->horasBaseDiaSuelto * 60;
        }

        $diasBloque = count($bloque->dias);

        if ($diasBloque === 0) {
            return 0;
        }

        return intdiv($parametros->horasBaseSemana((int) $bloque->numeroSemana) * 60, $diasBloque);
    }

    /**
     * @param  list<TurnoNomina>  $turnos
     */
    private function minutosTrabajados(array $turnos): int
    {
        $minutos = 0;

        foreach ($turnos as $turno) {
            $minutos += $turno->duracionMinutos();
        }

        return $minutos;
    }

    /**
     * @return list<string>
     */
    private function categorias(): array
    {
        return array_map(
            static fn (CategoriaHora $categoria): string => $categoria->value,
            CategoriaHora::valorables(),
        );
    }

    /**
     * @return list<CategoriaHora>
     */
    private function categoriasCategoria(): array
    {
        return CategoriaHora::valorables();
    }

    /**
     * Parámetros vigentes para una fecha. Si no existe coincidencia exacta usa
     * el registro vigente más cercano anterior (cruce de medianoche a otro mes).
     */
    private function parametrosPara(string $fecha): ParametrosNomina
    {
        if (isset($this->parametrosPorFecha[$fecha])) {
            return $this->parametrosPorFecha[$fecha];
        }

        $this->fechasSinParametros[$fecha] = true;

        $elegido = null;

        foreach ($this->parametrosOrdenados as $clave) {
            if ($clave <= $fecha) {
                $elegido = $this->parametrosPorFecha[$clave];
            }
        }

        if ($elegido instanceof ParametrosNomina) {
            return $elegido;
        }

        $primera = $this->parametrosOrdenados[0] ?? null;

        if ($primera === null) {
            throw new \RuntimeException('No hay parámetros de nómina cargados.');
        }

        return $this->parametrosPorFecha[$primera];
    }
}
