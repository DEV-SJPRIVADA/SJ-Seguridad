<?php

use App\Http\Controllers\Nomina\CalculadoraController;
use App\Http\Controllers\Nomina\EmpleadoNominaController;
use App\Http\Controllers\Nomina\LiquidacionNominaController;
use App\Http\Controllers\Nomina\NovedadNominaController;
use App\Http\Controllers\Nomina\ParametroNominaController;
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

        Route::get('/empleados', [EmpleadoNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('empleados.index');

        Route::post('/empleados', [EmpleadoNominaController::class, 'store'])
            ->middleware('can:nomina.parametros')
            ->name('empleados.store');

        Route::post('/empleados/{empleado}/estado', [EmpleadoNominaController::class, 'toggleActivo'])
            ->middleware('can:nomina.parametros')
            ->name('empleados.toggle');

        Route::get('/turnos', [TurnoNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('turnos.index');

        Route::post('/turnos', [TurnoNominaController::class, 'store'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.store');

        Route::delete('/turnos/{turno}', [TurnoNominaController::class, 'destroy'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.destroy');

        Route::get('/turnos/plantilla', [TurnoNominaController::class, 'plantilla'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.plantilla');

        Route::post('/turnos/importar', [TurnoNominaController::class, 'importar'])
            ->middleware('can:nomina.calcular')
            ->name('turnos.importar');

        Route::get('/novedades', [NovedadNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('novedades.index');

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

        Route::get('/liquidaciones', [LiquidacionNominaController::class, 'index'])
            ->middleware('can:nomina.access')
            ->name('liquidaciones.index');

        Route::get('/liquidaciones/datatable', [LiquidacionNominaController::class, 'datatable'])
            ->middleware('can:nomina.access')
            ->name('liquidaciones.datatable');

        Route::get('/liquidaciones/exportar', [LiquidacionNominaController::class, 'export'])
            ->middleware('can:nomina.exportar')
            ->name('liquidaciones.export');
    });
