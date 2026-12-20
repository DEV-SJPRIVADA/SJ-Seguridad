<?php

use App\Http\Controllers\Nomina\CalculadoraController;
use App\Http\Controllers\Nomina\EmpleadoNominaController;
use App\Http\Controllers\Nomina\LiquidacionNominaController;
use App\Http\Controllers\Nomina\NovedadNominaController;
use App\Http\Controllers\Nomina\ParametroNominaController;
use App\Http\Controllers\Nomina\ProgramacionTurnoController;
use App\Http\Controllers\Nomina\SerieTurnoController;
use App\Http\Controllers\Nomina\TurnoNominaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'password.changed'])
    ->prefix('nomina')
    ->name('nomina.')
    ->group(function (): void {
        Route::get('/calculadora', [CalculadoraController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('calculadora.index');

        Route::post('/calculadora', [CalculadoraController::class, 'calcular'])
            ->middleware('can:nomina.calcular')
            ->name('calculadora.calcular');

        // Exporta el cálculo mostrado recalculándolo con los mismos parámetros.
        Route::get('/calculadora/exportar', [CalculadoraController::class, 'exportar'])
            ->middleware('can:nomina.exportar')
            ->name('calculadora.exportar');

        Route::get('/empleados', [EmpleadoNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('empleados.index');

        Route::post('/empleados', [EmpleadoNominaController::class, 'store'])
            ->middleware('can:nomina.parametros')
            ->name('empleados.store');

        Route::post('/empleados/{empleado}/estado', [EmpleadoNominaController::class, 'toggleActivo'])
            ->middleware('can:nomina.parametros')
            ->name('empleados.toggle');

        // Editar nombre, notas, área y salario (con nueva vigencia si cambia).
        Route::put('/empleados/{empleado}', [EmpleadoNominaController::class, 'update'])
            ->middleware('can:nomina.parametros')
            ->whereNumber('empleado')
            ->name('empleados.update');

        // Borrar solo sin histórico; con liquidaciones se sugiere inactivar.
        Route::delete('/empleados/{empleado}', [EmpleadoNominaController::class, 'destroy'])
            ->middleware('can:nomina.parametros')
            ->whereNumber('empleado')
            ->name('empleados.destroy');

        Route::get('/turnos', [TurnoNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('turnos.index');

        Route::post('/turnos', [TurnoNominaController::class, 'store'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.store');

        // Vaciar la programación de un día concreto desde el modal de la grilla.
        Route::post('/turnos/dia/vaciar', [TurnoNominaController::class, 'vaciarDia'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.dia.vaciar');

        // Eliminar varios días (empleado + fecha) desde el modo eliminación.
        Route::post('/turnos/eliminar', [TurnoNominaController::class, 'destroySeleccion'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.eliminar');

        Route::delete('/turnos/{turno}', [TurnoNominaController::class, 'destroy'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.destroy');

        Route::get('/turnos/plantilla', [TurnoNominaController::class, 'plantilla'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.plantilla');

        Route::post('/turnos/importar', [TurnoNominaController::class, 'importar'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.importar');

        // Agregar a la programación del mes empleados que ya existen en el catálogo.
        Route::post('/turnos/programar', [TurnoNominaController::class, 'programar'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.programar');

        // Quitar un empleado de la programación del mes (no borra sus turnos).
        Route::post('/turnos/quitar/{empleado}', [TurnoNominaController::class, 'quitar'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.quitar');

        // Programaciones con nombre por mes: mismas reglas que capturar turnos.
        Route::post('/programaciones', [ProgramacionTurnoController::class, 'store'])
            ->middleware('can:nomina.calcular')
            ->name('programaciones.store');

        Route::put('/programaciones/{programacion}', [ProgramacionTurnoController::class, 'update'])
            ->middleware('can:nomina.calcular')
            ->name('programaciones.update');

        Route::delete('/programaciones/{programacion}', [ProgramacionTurnoController::class, 'destroy'])
            ->middleware('can:nomina.calcular')
            ->name('programaciones.destroy');

        // Series reutilizables: administrarlas es configuración, aplicarlas es captura.
        Route::post('/series', [SerieTurnoController::class, 'store'])
            ->middleware('can:nomina.parametros')
            ->name('series.store');

        Route::put('/series/{serie}', [SerieTurnoController::class, 'update'])
            ->middleware('can:nomina.parametros')
            ->name('series.update');

        Route::delete('/series/{serie}', [SerieTurnoController::class, 'destroy'])
            ->middleware('can:nomina.parametros')
            ->name('series.destroy');

        Route::post('/series/{serie}/preview', [SerieTurnoController::class, 'preview'])
            ->middleware('can:nomina.calcular')
            ->name('series.preview');

        Route::post('/series/{serie}/aplicar', [SerieTurnoController::class, 'aplicar'])
            ->middleware('can:nomina.calcular')
            ->name('series.aplicar');

        Route::get('/novedades', [NovedadNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('novedades.index');

        // Listado server-side: solo consulta, con los mismos filtros de la vista.
        Route::get('/novedades/datatable', [NovedadNominaController::class, 'datatable'])
            ->middleware('can:nomina.access')
            ->name('novedades.datatable');

        Route::post('/novedades', [NovedadNominaController::class, 'store'])
            ->middleware('can:nomina.calcular')
            ->name('novedades.store');

        Route::delete('/novedades/{novedad}', [NovedadNominaController::class, 'destroy'])
            ->middleware('can:nomina.calcular')
            ->name('novedades.destroy');

        Route::get('/parametros', [ParametroNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('parametros.index');

        Route::post('/parametros', [ParametroNominaController::class, 'store'])
            ->middleware('can:nomina.parametros')
            ->name('parametros.store');

        Route::post('/parametros/festivos', [ParametroNominaController::class, 'storeFestivo'])
            ->middleware('can:nomina.parametros')
            ->name('parametros.festivos.store');

        Route::delete('/parametros/festivos/{festivo}', [ParametroNominaController::class, 'destroyFestivo'])
            ->middleware('can:nomina.parametros')
            ->name('parametros.festivos.destroy');

        // Tipos de novedad: las banderas definen su efecto en el cálculo.
        Route::post('/parametros/tipos', [ParametroNominaController::class, 'storeTipo'])
            ->middleware('can:nomina.parametros')
            ->name('parametros.tipos.store');

        Route::put('/parametros/tipos/{tipo}', [ParametroNominaController::class, 'updateTipo'])
            ->middleware('can:nomina.parametros')
            ->name('parametros.tipos.update');

        // Corrección de una vigencia mal registrada (fecha o valores).
        Route::put('/parametros/{parametro}', [ParametroNominaController::class, 'update'])
            ->middleware('can:nomina.parametros')
            ->whereNumber('parametro')
            ->name('parametros.update');

        // Eliminar una vigencia registrada por error; el histórico conserva su snapshot.
        Route::delete('/parametros/{parametro}', [ParametroNominaController::class, 'destroy'])
            ->middleware('can:nomina.parametros')
            ->whereNumber('parametro')
            ->name('parametros.destroy');

        Route::get('/liquidaciones', [LiquidacionNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('liquidaciones.index');

        Route::get('/liquidaciones/datatable', [LiquidacionNominaController::class, 'datatable'])
            ->middleware('can:nomina.access')
            ->name('liquidaciones.datatable');

        Route::get('/liquidaciones/exportar', [LiquidacionNominaController::class, 'export'])
            ->middleware('can:nomina.exportar')
            ->name('liquidaciones.export');

        // Detalle de una quincena guardada: el JSON vive en `detalle_json`.
        Route::get('/liquidaciones/{liquidacion}', [LiquidacionNominaController::class, 'show'])
            ->middleware('can:nomina.access')
            ->whereNumber('liquidacion')
            ->name('liquidaciones.show');

        Route::get('/liquidaciones/{liquidacion}/exportar', [LiquidacionNominaController::class, 'exportOne'])
            ->middleware('can:nomina.exportar')
            ->whereNumber('liquidacion')
            ->name('liquidaciones.export-one');

        // Eliminar una quincena del histórico: corrige validaciones mal guardadas.
        Route::delete('/liquidaciones/{liquidacion}', [LiquidacionNominaController::class, 'destroy'])
            ->middleware('can:nomina.calcular')
            ->whereNumber('liquidacion')
            ->name('liquidaciones.destroy');
    });
