<?php

use App\Http\Controllers\GestionHumana\AcreditacionesController;
use App\Http\Controllers\GestionHumana\ArchivoController;
use App\Http\Controllers\GestionHumana\CartasNotificacionController;
use App\Http\Controllers\GestionHumana\ClienteInternoController;
use App\Http\Controllers\GestionHumana\ContratacionLetterController;
use App\Http\Controllers\GestionHumana\CursosCatalogController;
use App\Http\Controllers\GestionHumana\CursosController;
use App\Http\Controllers\GestionHumana\DesvinculacionesController;
use App\Http\Controllers\GestionHumana\FichaEmpleadosCatalogController;
use App\Http\Controllers\GestionHumana\FichaEmpleadosController;
use App\Http\Controllers\GestionHumana\FichaEmpleadosPolicyController;
use App\Http\Controllers\GestionHumana\FichaTypeLetterController;
use App\Http\Controllers\GestionHumana\FormacionController;
use App\Http\Controllers\GestionHumana\GestionHumanaAreaDashboardController;
use App\Http\Controllers\GestionHumana\InasistenciasController;
use App\Http\Controllers\GestionHumana\MtSt04Controller;
use App\Http\Controllers\GestionHumana\PlantillasWordController;
use App\Http\Controllers\GestionHumana\ReportesNovedadesController;
use App\Http\Controllers\GestionHumana\ReportesNovedadesIncapacidadesController;
use App\Http\Controllers\GestionHumana\ReportesNovedadesPermisosController;
use App\Http\Controllers\GestionHumana\ReportesNovedadesRetirosController;
use App\Http\Controllers\GestionHumana\ReportesNovedadesVacacionesController;
use App\Http\Controllers\GestionHumana\SeleccionController;
use App\Http\Controllers\GestionHumana\TerminationLetterController;
use Illuminate\Support\Facades\Route;

// Dashboard de área GH (informe mensual) — board `dashboard`.
Route::middleware(['password.changed'])
    ->prefix('gestion-humana')
    ->name('gestion-humana.')
    ->group(function (): void {
        Route::get('/dashboard', [GestionHumanaAreaDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/metrics', [GestionHumanaAreaDashboardController::class, 'metrics'])->name('dashboard.metrics');
        Route::post('/dashboard/export', [GestionHumanaAreaDashboardController::class, 'export'])->name('dashboard.export');

        // Catálogo conceptos/áreas ↔ cargos (mismo permiso del tablero).
        Route::get('/dashboard/conceptos', [GestionHumanaAreaDashboardController::class, 'conceptosIndex'])->name('dashboard.conceptos.index');
        Route::post('/dashboard/conceptos', [GestionHumanaAreaDashboardController::class, 'conceptosStore'])->name('dashboard.conceptos.store');
        Route::patch('/dashboard/conceptos/{concepto}', [GestionHumanaAreaDashboardController::class, 'conceptosUpdate'])->name('dashboard.conceptos.update');
        Route::delete('/dashboard/conceptos/{concepto}', [GestionHumanaAreaDashboardController::class, 'conceptosDestroy'])->name('dashboard.conceptos.destroy');
        Route::post('/dashboard/conceptos/{concepto}/cargos', [GestionHumanaAreaDashboardController::class, 'cargosStore'])->name('dashboard.conceptos.cargos.store');
        Route::delete('/dashboard/concepto-cargos/{cargo}', [GestionHumanaAreaDashboardController::class, 'cargosDestroy'])->name('dashboard.concepto-cargos.destroy');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/ficha-empleados/catalogos')
    ->name('gestion-humana.ficha-empleados.catalogs.')
    ->group(function (): void {
        Route::get('/', [FichaEmpleadosCatalogController::class, 'index'])->name('index');
        // Interruptor de apertura de colas (permiso ficha_empleados.policy o manage.users).
        Route::patch('/apertura-colas', [FichaEmpleadosPolicyController::class, 'update'])->name('policy.update');
        Route::post('/{type}', [FichaEmpleadosCatalogController::class, 'store'])->name('store');
        Route::patch('/{type}/{item}', [FichaEmpleadosCatalogController::class, 'update'])->name('update');
        Route::delete('/{type}/{item}', [FichaEmpleadosCatalogController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/ficha-empleados/empleados')
    ->name('gestion-humana.ficha-empleados.employees.')
    ->group(function (): void {
        Route::get('/nuevo', [FichaEmpleadosController::class, 'create'])->name('create');
        Route::post('/nuevo', [FichaEmpleadosController::class, 'store'])->name('store');
        Route::get('/', [FichaEmpleadosController::class, 'index'])->name('index');
        Route::get('/datatable', [FichaEmpleadosController::class, 'datatable'])->name('datatable');
        Route::get('/exportar', [FichaEmpleadosController::class, 'exportExcel'])->name('export');
        Route::get('/exportar-pendientes', [FichaEmpleadosController::class, 'exportPendientes'])->name('export-pendientes');
        Route::get('/plantilla-importacion', [FichaEmpleadosController::class, 'importTemplate'])->name('import-template');
        Route::get('/plantilla-importacion/exportar', [FichaEmpleadosController::class, 'exportImportTemplate'])->name('export-import-template');
        Route::get('/exportar-archivo', [FichaEmpleadosController::class, 'exportArchiveTemplate'])->name('export-archive-template');
        Route::post('/importar', [FichaEmpleadosController::class, 'import'])->name('import');
        Route::get('/importar/reporte/{token}', [FichaEmpleadosController::class, 'downloadImportReport'])->name('import-report');
        Route::get('/{fichaEntry}/ficha', [FichaEmpleadosController::class, 'editFicha'])->name('ficha.edit');
        Route::patch('/{fichaEntry}/ficha', [FichaEmpleadosController::class, 'updateFicha'])->name('ficha.update');
        Route::post('/{fichaEntry}/desvincular', [FichaEmpleadosController::class, 'terminate'])->name('ficha.terminate');
        Route::get('/{fichaEntry}/desvincular/novedades', [FichaEmpleadosController::class, 'terminateNovedadesCheck'])->name('ficha.terminate.novedades');
        Route::get('/{fichaEntry}/carta-contratacion', [ContratacionLetterController::class, 'quickForm'])->name('contratacion.quick');
        Route::post('/{fichaEntry}/carta-contratacion', [ContratacionLetterController::class, 'generateQuick'])->name('contratacion.quick.generate');
        Route::get('/{fichaEntry}/cursos', [FichaEmpleadosController::class, 'employeeCursos'])->name('cursos');
        Route::get('/{fichaEntry}/cursos/{employeeCurso}/documento', [FichaEmpleadosController::class, 'downloadEmployeeCursoDocument'])->name('cursos.document');
        Route::get('/periodos/{period}/cartas/plantillas', [TerminationLetterController::class, 'templates'])->name('period.letters.templates');
        Route::post('/periodos/{period}/cartas/generar', [TerminationLetterController::class, 'generate'])->name('period.letters.generate');
        Route::get('/periodos/{period}/cartas/descargar', [TerminationLetterController::class, 'download'])->name('period.letters.download');
        Route::get('/periodos/{period}/cartas/firmas', [TerminationLetterController::class, 'firmas'])->name('period.letters.firmas');
        Route::get('/periodos/{period}/contratacion/plantillas', [ContratacionLetterController::class, 'templates'])->name('contratacion.templates');
        Route::post('/periodos/{period}/contratacion/generar', [ContratacionLetterController::class, 'generate'])->name('contratacion.generate');
        Route::get('/periodos/{period}/contratacion/firmas', [ContratacionLetterController::class, 'firmas'])->name('contratacion.firmas');
        // Tipos genéricos del catálogo (no contratación/desvinculación): activo o cerrado.
        Route::get('/periodos/{period}/tipos/{typeCode}/plantillas', [FichaTypeLetterController::class, 'templates'])
            ->where('typeCode', '[A-Za-z0-9_-]+')
            ->name('type-letters.templates');
        Route::post('/periodos/{period}/tipos/{typeCode}/generar', [FichaTypeLetterController::class, 'generate'])
            ->where('typeCode', '[A-Za-z0-9_-]+')
            ->name('type-letters.generate');
        Route::get('/periodos/{period}/tipos/{typeCode}/firmas', [FichaTypeLetterController::class, 'firmas'])
            ->where('typeCode', '[A-Za-z0-9_-]+')
            ->name('type-letters.firmas');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/archivo')
    ->name('gestion-humana.archivo.')
    ->group(function (): void {
        Route::get('/', [ArchivoController::class, 'index'])->name('index');
        Route::get('/historias-laborales', [ArchivoController::class, 'laborHistories'])->name('labor-histories.index');
        Route::get('/historias-laborales/datatable', [ArchivoController::class, 'laborHistoriesDatatable'])->name('labor-histories.datatable');
        Route::get('/historias-laborales/exportar', [ArchivoController::class, 'exportLaborHistories'])->name('labor-histories.export');
        Route::get('/historial-consultas', [ArchivoController::class, 'consultationHistory'])->name('consultation-history.index');
        Route::get('/historial-consultas/exportar', [ArchivoController::class, 'exportConsultationHistory'])->name('consultation-history.export');
        Route::post('/consultar', [ArchivoController::class, 'consult'])->name('consult');
        Route::patch('/historial-consultas/{consultationItem}', [ArchivoController::class, 'updateConsultationItem'])->name('consultation-history.update');
        Route::post('/importar', [ArchivoController::class, 'import'])->name('import');
        Route::get('/importar/reporte/{token}', [ArchivoController::class, 'downloadImportReport'])->name('import-report');
        Route::patch('/{fichaEntry}', [ArchivoController::class, 'update'])->name('update');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/plantillas-word')
    ->name('gestion-humana.plantillas-word.')
    ->group(function (): void {
        Route::get('/', [PlantillasWordController::class, 'index'])->name('index');

        Route::post('/tipos', [PlantillasWordController::class, 'storeType'])->name('types.store');
        Route::patch('/tipos/{type}', [PlantillasWordController::class, 'updateType'])->name('types.update');
        Route::delete('/tipos/{type}', [PlantillasWordController::class, 'destroyType'])->name('types.destroy');

        Route::post('/plantillas', [PlantillasWordController::class, 'storeTemplate'])->name('templates.store');
        Route::patch('/plantillas/{template}', [PlantillasWordController::class, 'updateTemplate'])->name('templates.update');
        Route::post('/plantillas/{template}/reemplazar', [PlantillasWordController::class, 'replaceTemplate'])->name('templates.replace');
        Route::delete('/plantillas/{template}', [PlantillasWordController::class, 'destroyTemplate'])->name('templates.destroy');
        Route::get('/plantillas/{template}/descargar', [PlantillasWordController::class, 'downloadTemplate'])->name('templates.download');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/cartas-notificacion')
    ->name('gestion-humana.cartas-notificacion.')
    ->group(function (): void {
        Route::get('/', [CartasNotificacionController::class, 'index'])->name('index');
        Route::post('/lookup', [CartasNotificacionController::class, 'lookup'])->name('lookup');
        Route::get('/import-template', [CartasNotificacionController::class, 'importTemplate'])->name('import-template');
        Route::post('/import-preview', [CartasNotificacionController::class, 'importPreview'])->name('import-preview');
        Route::post('/generar', [CartasNotificacionController::class, 'generate'])->name('generate');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/inasistencias')
    ->name('gestion-humana.inasistencias.')
    ->group(function (): void {
        Route::get('/', [InasistenciasController::class, 'generar'])->name('index');
        Route::get('/generar', [InasistenciasController::class, 'generar'])->name('generar');
        Route::get('/historico', [InasistenciasController::class, 'historico'])->name('historico');
        Route::get('/historico/export', [InasistenciasController::class, 'exportHistorico'])->name('historico.export');
        Route::post('/lookup', [InasistenciasController::class, 'lookup'])->name('lookup');
        Route::get('/import-template', [InasistenciasController::class, 'importTemplate'])->name('import-template');
        Route::post('/import-preview', [InasistenciasController::class, 'importPreview'])->name('import-preview');
        Route::post('/generar', [InasistenciasController::class, 'generate'])->name('generate');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/desvinculaciones')
    ->name('gestion-humana.desvinculaciones.')
    ->group(function (): void {
        Route::get('/', [DesvinculacionesController::class, 'index'])->name('index');
        Route::get('/dashboard', [DesvinculacionesController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/metrics', [DesvinculacionesController::class, 'dashboardMetrics'])->name('dashboard.metrics');
        Route::get('/masivos', [DesvinculacionesController::class, 'masivos'])->name('masivos');
        Route::get('/masivos/plantillas', [DesvinculacionesController::class, 'templates'])->name('masivos.templates');
        Route::get('/masivos/firmas', [DesvinculacionesController::class, 'signatories'])->name('masivos.signatories');
        Route::post('/masivos/lookup', [DesvinculacionesController::class, 'lookup'])->name('masivos.lookup');
        Route::post('/masivos/procesar', [DesvinculacionesController::class, 'process'])->name('masivos.process');
        Route::get('/masivos/descarga/{token}', [DesvinculacionesController::class, 'downloadZip'])->name('masivos.download');
        Route::get('/seguimientos', [DesvinculacionesController::class, 'seguimientos'])->name('seguimientos');
        Route::get('/seguimientos/datatable', [DesvinculacionesController::class, 'seguimientosDatatable'])->name('seguimientos.datatable');
        Route::get('/seguimientos/exportar', [DesvinculacionesController::class, 'exportSeguimientos'])->name('seguimientos.export');
        Route::get('/seguimientos/exportar-centro-costo', [DesvinculacionesController::class, 'exportSeguimientosCentroCosto'])->name('seguimientos.export-centro-costo');
        Route::post('/seguimientos/importar-historico', [DesvinculacionesController::class, 'importHistorico'])->name('seguimientos.import-historico');
        Route::patch('/seguimientos/{followup}', [DesvinculacionesController::class, 'updateSeguimiento'])->name('seguimientos.update');
        Route::post('/seguimientos/{followup}/revertir', [DesvinculacionesController::class, 'revertSeguimiento'])->name('seguimientos.revert');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/cursos')
    ->name('gestion-humana.cursos.')
    ->group(function (): void {
        Route::get('/', [CursosController::class, 'index'])->name('index');
        Route::get('/dashboard', [CursosController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/metrics', [CursosController::class, 'dashboardMetrics'])->name('dashboard.metrics');
        Route::get('/registros', [CursosController::class, 'registros'])->name('registros');
        Route::get('/registros/datatable', [CursosController::class, 'datatable'])->name('registros.datatable');
        Route::get('/registros/bulk-selectable', [CursosController::class, 'bulkSelectable'])->name('registros.bulk-selectable');
        Route::get('/registros/lookup', [CursosController::class, 'lookup'])->name('registros.lookup');
        Route::get('/registros/exportar', [CursosController::class, 'export'])->name('registros.export');
        Route::get('/registros/plantilla-importacion', [CursosController::class, 'importTemplate'])->name('registros.import-template');
        Route::post('/registros/importar', [CursosController::class, 'import'])->name('registros.import');
        Route::get('/registros/importar/reporte/{token}', [CursosController::class, 'downloadImportReport'])->name('registros.import-report');
        Route::post('/registros', [CursosController::class, 'store'])->name('registros.store');
        Route::post('/registros/marcar-solicitado', [CursosController::class, 'bulkMarkSolicitado'])->name('registros.bulk-mark-solicitado');
        Route::post('/registros/pendientes/{pending}/omitir', [CursosController::class, 'omitPending'])
            ->name('registros.pendientes.omit');
        Route::patch('/registros/{employeeCurso}', [CursosController::class, 'update'])->name('registros.update');
        Route::delete('/registros/{employeeCurso}', [CursosController::class, 'destroy'])->name('registros.destroy');
        Route::get('/registros/{employeeCurso}/documento', [CursosController::class, 'downloadDocument'])->name('registros.document.download');
        Route::post('/registros/{employeeCurso}/documento', [CursosController::class, 'uploadDocument'])->name('registros.document.upload');
        Route::delete('/registros/{employeeCurso}/documento', [CursosController::class, 'destroyDocument'])->name('registros.document.destroy');

        Route::get('/validaciones', [CursosController::class, 'validaciones'])->name('validaciones');
        Route::get('/validaciones/datatable', [CursosController::class, 'validacionesDatatable'])->name('validaciones.datatable');
        Route::get('/validaciones/exportar', [CursosController::class, 'validacionesExport'])->name('validaciones.export');
        Route::get('/validaciones/bulk-selectable', [CursosController::class, 'validacionesBulkSelectable'])->name('validaciones.bulk-selectable');

        Route::get('/catalogo', [CursosCatalogController::class, 'index'])->name('catalogo');
        Route::get('/catalogo/opciones', [CursosCatalogController::class, 'options'])->name('catalogo.options');
        Route::post('/catalogo/escuelas', [CursosCatalogController::class, 'storeEscuela'])->name('catalogo.escuelas.store');
        Route::patch('/catalogo/escuelas/{cursoEscuela}', [CursosCatalogController::class, 'updateEscuela'])->name('catalogo.escuelas.update');
        Route::delete('/catalogo/escuelas/{cursoEscuela}', [CursosCatalogController::class, 'destroyEscuela'])->name('catalogo.escuelas.destroy');
        Route::post('/catalogo', [CursosCatalogController::class, 'store'])->name('catalogo.store');
        Route::patch('/catalogo/{cursoTipo}', [CursosCatalogController::class, 'update'])->name('catalogo.update');
        Route::delete('/catalogo/{cursoTipo}', [CursosCatalogController::class, 'destroy'])->name('catalogo.destroy');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/formacion')
    ->name('gestion-humana.formacion.')
    ->group(function (): void {
        Route::get('/', [FormacionController::class, 'index'])->name('index');
        Route::get('/dashboard', [FormacionController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/metrics', [FormacionController::class, 'dashboardMetrics'])->name('dashboard.metrics');
        Route::get('/formaciones', [FormacionController::class, 'formaciones'])->name('formaciones');
        Route::get('/formaciones/datatable', [FormacionController::class, 'formacionesDatatable'])->name('formaciones.datatable');
        Route::get('/formaciones/exportar', [FormacionController::class, 'formacionesExport'])->name('formaciones.export');
        Route::get('/formaciones/plantilla-importacion', [FormacionController::class, 'importTemplate'])->name('formaciones.import-template');
        Route::post('/formaciones/importar', [FormacionController::class, 'import'])->name('formaciones.import');
        Route::get('/formaciones/opciones', [FormacionController::class, 'formacionesOptions'])->name('formaciones.options');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/mt-st-04')
    ->name('gestion-humana.mt-st-04.')
    ->group(function (): void {
        Route::get('/', [MtSt04Controller::class, 'index'])->name('index');
        Route::get('/dashboard', [MtSt04Controller::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/metrics', [MtSt04Controller::class, 'dashboardMetrics'])->name('dashboard.metrics');

        Route::get('/matriz', [MtSt04Controller::class, 'matriz'])->name('matriz');
        Route::get('/matriz/datatable', [MtSt04Controller::class, 'matrizDatatable'])->name('matriz.datatable');
        Route::get('/matriz/exportar', [MtSt04Controller::class, 'exportMatriz'])->name('matriz.export');
        Route::get('/matriz/plantilla-importacion', [MtSt04Controller::class, 'importTemplate'])->name('matriz.import-template');
        Route::post('/matriz/importar', [MtSt04Controller::class, 'importMatriz'])->name('matriz.import');
        Route::get('/matriz/lookup', [MtSt04Controller::class, 'matrizLookup'])->name('matriz.lookup');
        Route::post('/matriz', [MtSt04Controller::class, 'storeMatriz'])->name('matriz.store');
        Route::patch('/matriz/{registro}', [MtSt04Controller::class, 'updateMatriz'])->name('matriz.update');
        Route::delete('/matriz/{registro}', [MtSt04Controller::class, 'destroyMatriz'])->name('matriz.destroy');

        Route::get('/validaciones', [MtSt04Controller::class, 'validaciones'])->name('validaciones');
        Route::get('/validaciones/datatable', [MtSt04Controller::class, 'validacionesDatatable'])->name('validaciones.datatable');
        Route::get('/validaciones/exportar', [MtSt04Controller::class, 'exportValidaciones'])->name('validaciones.export');
        Route::post('/validaciones/omitir', [MtSt04Controller::class, 'omitRequiresPsicofisicos'])->name('validaciones.omit');
        Route::post('/validaciones/habilitar', [MtSt04Controller::class, 'enableRequiresPsicofisicos'])->name('validaciones.enable');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/seleccion')
    ->name('gestion-humana.seleccion.')
    ->group(function (): void {
        Route::get('/', [SeleccionController::class, 'index'])->name('index');
        Route::get('/dashboard', [SeleccionController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/metrics', [SeleccionController::class, 'dashboardMetrics'])->name('dashboard.metrics');

        Route::get('/ingresos', [SeleccionController::class, 'ingresos'])->name('ingresos');
        Route::get('/ingresos/datatable', [SeleccionController::class, 'ingresosDatatable'])->name('ingresos.datatable');
        Route::get('/ingresos/lookup-cedula', [SeleccionController::class, 'ingresosLookupCedula'])->name('ingresos.lookup-cedula');
        Route::get('/ingresos/lookup-perfil', [SeleccionController::class, 'ingresosLookupPerfil'])->name('ingresos.lookup-perfil');
        Route::get('/ingresos/exportar', [SeleccionController::class, 'ingresosExport'])->name('ingresos.export');
        Route::get('/ingresos/plantilla-importacion', [SeleccionController::class, 'ingresosImportTemplate'])->name('ingresos.import-template');
        Route::post('/ingresos/importar', [SeleccionController::class, 'ingresosImport'])->name('ingresos.import');
        Route::get('/ingresos/importar/reporte/{token}', [SeleccionController::class, 'ingresosImportReport'])->name('ingresos.import-report');
        Route::post('/ingresos', [SeleccionController::class, 'storeIngreso'])->name('ingresos.store');
        Route::patch('/ingresos/{seleccionIngreso}', [SeleccionController::class, 'updateIngreso'])->name('ingresos.update');
        Route::delete('/ingresos/{seleccionIngreso}', [SeleccionController::class, 'destroyIngreso'])->name('ingresos.destroy');

        Route::get('/examenes', [SeleccionController::class, 'examenes'])->name('examenes');
        Route::get('/examenes/datatable', [SeleccionController::class, 'examenesDatatable'])->name('examenes.datatable');
        Route::get('/examenes/lookup-cedula', [SeleccionController::class, 'examenesLookupCedula'])->name('examenes.lookup-cedula');
        Route::get('/examenes/lookup-ingreso', [SeleccionController::class, 'examenesLookupIngreso'])->name('examenes.lookup-ingreso');
        Route::get('/examenes/exportar', [SeleccionController::class, 'examenesExport'])->name('examenes.export');
        Route::get('/examenes/historial', [SeleccionController::class, 'examenesHistorial'])->name('examenes.historial');
        Route::post('/examenes', [SeleccionController::class, 'storeExamen'])->name('examenes.store');
        Route::patch('/examenes/{seleccionExamenOcupacional}', [SeleccionController::class, 'updateExamen'])->name('examenes.update');
        Route::delete('/examenes/{seleccionExamenOcupacional}', [SeleccionController::class, 'destroyExamen'])->name('examenes.destroy');

        Route::get('/catalogos', [SeleccionController::class, 'catalogos'])->name('catalogos');
        Route::post('/catalogos/{type}', [SeleccionController::class, 'storeCatalog'])->name('catalogos.store');
        Route::patch('/catalogos/{type}/{item}', [SeleccionController::class, 'updateCatalog'])->name('catalogos.update');
        Route::delete('/catalogos/{type}/{item}', [SeleccionController::class, 'destroyCatalog'])->name('catalogos.destroy');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/cliente-interno')
    ->name('gestion-humana.cliente-interno.')
    ->group(function (): void {
        Route::get('/', [ClienteInternoController::class, 'index'])->name('index');
        Route::get('/dashboard', [ClienteInternoController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/metrics', [ClienteInternoController::class, 'dashboardMetrics'])->name('dashboard.metrics');

        Route::get('/solicitudes', [ClienteInternoController::class, 'solicitudes'])->name('solicitudes');
        Route::get('/solicitudes/datatable', [ClienteInternoController::class, 'solicitudesDatatable'])->name('solicitudes.datatable');
        Route::get('/solicitudes/exportar', [ClienteInternoController::class, 'solicitudesExport'])->name('solicitudes.export');
        Route::get('/solicitudes/plantilla-importacion', [ClienteInternoController::class, 'importTemplate'])->name('solicitudes.import-template');
        Route::get('/solicitudes/periodo-conteo', [ClienteInternoController::class, 'periodCount'])->name('solicitudes.period-count');
        Route::get('/solicitudes/lookup-ficha', [ClienteInternoController::class, 'solicitudesLookupFicha'])->name('solicitudes.lookup-ficha');
        Route::post('/solicitudes/importar', [ClienteInternoController::class, 'import'])->name('solicitudes.import');
        Route::post('/solicitudes', [ClienteInternoController::class, 'storeSolicitud'])->name('solicitudes.store');
        Route::patch('/solicitudes/{clienteInternoSolicitud}', [ClienteInternoController::class, 'updateSolicitud'])->name('solicitudes.update');
        Route::delete('/solicitudes/{clienteInternoSolicitud}', [ClienteInternoController::class, 'destroySolicitud'])->name('solicitudes.destroy');

        Route::get('/cartas-vacaciones', [ClienteInternoController::class, 'cartasVacaciones'])->name('cartas-vacaciones');
        Route::post('/cartas-vacaciones/lookup', [ClienteInternoController::class, 'cartasVacacionesLookup'])->name('cartas-vacaciones.lookup');
        Route::post('/cartas-vacaciones/generar', [ClienteInternoController::class, 'cartasVacacionesGenerate'])->name('cartas-vacaciones.generate');

        Route::get('/catalogos', [ClienteInternoController::class, 'catalogos'])->name('catalogos');
        Route::post('/catalogos/{type}', [ClienteInternoController::class, 'storeCatalog'])->name('catalogos.store');
        Route::patch('/catalogos/{type}/{item}', [ClienteInternoController::class, 'updateCatalog'])->name('catalogos.update');
        Route::delete('/catalogos/{type}/{item}', [ClienteInternoController::class, 'destroyCatalog'])->name('catalogos.destroy');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/acreditaciones')
    ->name('gestion-humana.acreditaciones.')
    ->group(function (): void {
        Route::get('/', [AcreditacionesController::class, 'index'])->name('index');
        Route::get('/dashboard', [AcreditacionesController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/metrics', [AcreditacionesController::class, 'dashboardMetrics'])->name('dashboard.metrics');
        Route::get('/acreditados', [AcreditacionesController::class, 'acreditados'])->name('acreditados');
        Route::get('/acreditados/datatable', [AcreditacionesController::class, 'acreditadosDatatable'])->name('acreditados.datatable');
        Route::get('/acreditados/bulk-selectable', [AcreditacionesController::class, 'bulkSelectable'])->name('acreditados.bulk-selectable');
        Route::post('/acreditados/bulk-update', [AcreditacionesController::class, 'bulkUpdate'])->name('acreditados.bulk-update');
        Route::get('/acreditados/lookup', [AcreditacionesController::class, 'acreditadosLookup'])->name('acreditados.lookup');
        Route::get('/acreditados/exportar', [AcreditacionesController::class, 'exportAcreditados'])->name('acreditados.export');
        Route::get('/acreditados/exportar-pendientes', [AcreditacionesController::class, 'exportPendientesSinAcreditacion'])
            ->name('acreditados.export-pendientes');
        Route::get('/acreditados/plantilla-importacion', [AcreditacionesController::class, 'importTemplate'])->name('acreditados.import-template');
        Route::post('/acreditados/importar', [AcreditacionesController::class, 'importAcreditados'])->name('acreditados.import');
        Route::get('/acreditados/importar/reporte/{token}', [AcreditacionesController::class, 'downloadImportReport'])->name('acreditados.import-report');
        Route::post('/acreditados', [AcreditacionesController::class, 'storeAcreditado'])->name('acreditados.store');
        Route::post('/acreditados/pendientes/{pending}/omitir', [AcreditacionesController::class, 'omitAcreditacionPending'])
            ->name('acreditados.pendientes.omit');
        Route::patch('/acreditados/{acreditacionAcreditado}', [AcreditacionesController::class, 'updateAcreditado'])->name('acreditados.update');
        Route::delete('/acreditados/{acreditacionAcreditado}', [AcreditacionesController::class, 'destroyAcreditado'])->name('acreditados.destroy');
        Route::get('/reporte-diario', [AcreditacionesController::class, 'reporteDiario'])->name('reporte-diario');
        Route::get('/reporte-diario/datatable', [AcreditacionesController::class, 'reporteDiarioDatatable'])->name('reporte-diario.datatable');
        Route::get('/reporte-diario/exportar', [AcreditacionesController::class, 'exportReporteDiario'])->name('reporte-diario.export');
        Route::post('/reporte-diario/importar', [AcreditacionesController::class, 'importReporteDiario'])->name('reporte-diario.import');
        Route::get('/reporte-diario/importar/reporte/{token}', [AcreditacionesController::class, 'downloadReporteDiarioImportReport'])->name('reporte-diario.import-report');
        Route::get('/reporte-diario/cargas', [AcreditacionesController::class, 'reporteDiarioCargas'])->name('reporte-diario.cargas');
        Route::get('/validaciones', [AcreditacionesController::class, 'validaciones'])->name('validaciones');
        Route::post('/validaciones/ejecutar', [AcreditacionesController::class, 'validacionesRun'])->name('validaciones.run');
        Route::get('/validaciones/datatable', [AcreditacionesController::class, 'validacionesDatatable'])->name('validaciones.datatable');
        Route::get('/validaciones/bulk-selectable', [AcreditacionesController::class, 'validacionesBulkSelectable'])->name('validaciones.bulk-selectable');
        Route::get('/validaciones/exportar', [AcreditacionesController::class, 'exportValidaciones'])->name('validaciones.export');
        Route::get('/validaciones/exportar-consolidado', [AcreditacionesController::class, 'exportValidacionesConsolidado'])->name('validaciones.export-consolidated');
        Route::get('/export-apo', [AcreditacionesController::class, 'exportApo'])->name('export-apo');
        Route::post('/export-apo/manual/prefill', [AcreditacionesController::class, 'exportApoPrefillManual'])->name('export-apo.manual.prefill');
        Route::post('/export-apo/manual/generar', [AcreditacionesController::class, 'exportApoGenerateManual'])->name('export-apo.manual.generate');
        Route::get('/catalogo', [AcreditacionesController::class, 'catalogo'])->name('catalogo');
        Route::post('/catalogo', [AcreditacionesController::class, 'storeCatalogo'])->name('catalogo.store');
        Route::patch('/catalogo/export-apo-params', [AcreditacionesController::class, 'updateExportApoParams'])->name('catalogo.export-apo-params.update');
        Route::patch('/catalogo/{acreditacionCargo}', [AcreditacionesController::class, 'updateCatalogo'])->name('catalogo.update');
        Route::delete('/catalogo/{acreditacionCargo}', [AcreditacionesController::class, 'destroyCatalogo'])->name('catalogo.destroy');
    });

Route::middleware(['password.changed'])
    ->prefix('gestion-humana/reportes-novedades')
    ->name('gestion-humana.reportes-novedades.')
    ->group(function (): void {
        Route::get('/', [ReportesNovedadesController::class, 'index'])->name('index');
        Route::post('/lookup', [ReportesNovedadesController::class, 'lookup'])->name('lookup');
        // Cruce entre novedades antes de confirmar un alta (Vacaciones / Incapacidades / Permisos).
        Route::get('/cruces', [ReportesNovedadesController::class, 'overlaps'])->name('overlaps');

        Route::get('/vacaciones', [ReportesNovedadesVacacionesController::class, 'index'])->name('vacaciones');
        Route::get('/vacaciones/datatable', [ReportesNovedadesVacacionesController::class, 'datatable'])->name('vacaciones.datatable');
        Route::get('/vacaciones/exportar', [ReportesNovedadesVacacionesController::class, 'export'])->name('vacaciones.export');
        Route::get('/vacaciones/historial', [ReportesNovedadesVacacionesController::class, 'historial'])->name('vacaciones.historial');
        Route::post('/vacaciones', [ReportesNovedadesVacacionesController::class, 'store'])->name('vacaciones.store');
        Route::get('/vacaciones/{vacacion}/carta-word', [ReportesNovedadesVacacionesController::class, 'downloadCarta'])->name('vacaciones.carta-word');
        Route::patch('/vacaciones/{vacacion}', [ReportesNovedadesVacacionesController::class, 'update'])->name('vacaciones.update');
        Route::patch('/vacaciones/{vacacion}/review', [ReportesNovedadesVacacionesController::class, 'review'])->name('vacaciones.review');
        Route::delete('/vacaciones/{vacacion}', [ReportesNovedadesVacacionesController::class, 'destroy'])->name('vacaciones.destroy');

        Route::get('/incapacidades', [ReportesNovedadesIncapacidadesController::class, 'index'])->name('incapacidades');
        Route::get('/incapacidades/datatable', [ReportesNovedadesIncapacidadesController::class, 'datatable'])->name('incapacidades.datatable');
        Route::get('/incapacidades/exportar', [ReportesNovedadesIncapacidadesController::class, 'export'])->name('incapacidades.export');
        Route::get('/incapacidades/historial', [ReportesNovedadesIncapacidadesController::class, 'historial'])->name('incapacidades.historial');
        Route::post('/incapacidades', [ReportesNovedadesIncapacidadesController::class, 'store'])->name('incapacidades.store');
        Route::patch('/incapacidades/{incapacidad}', [ReportesNovedadesIncapacidadesController::class, 'update'])->name('incapacidades.update');
        Route::patch('/incapacidades/{incapacidad}/review', [ReportesNovedadesIncapacidadesController::class, 'review'])->name('incapacidades.review');
        Route::delete('/incapacidades/{incapacidad}', [ReportesNovedadesIncapacidadesController::class, 'destroy'])->name('incapacidades.destroy');
        Route::get('/incapacidades/{incapacidad}/adjuntos', [ReportesNovedadesIncapacidadesController::class, 'attachments'])->name('incapacidades.attachments.index');
        Route::post('/incapacidades/{incapacidad}/adjuntos', [ReportesNovedadesIncapacidadesController::class, 'storeAttachments'])->name('incapacidades.attachments.store');
        Route::get('/incapacidades/{incapacidad}/adjuntos/{adjunto}', [ReportesNovedadesIncapacidadesController::class, 'downloadAttachment'])->name('incapacidades.attachments.download');
        Route::get('/incapacidades/{incapacidad}/adjuntos/{adjunto}/vista-previa', [ReportesNovedadesIncapacidadesController::class, 'previewAttachment'])->name('incapacidades.attachments.preview');
        Route::delete('/incapacidades/{incapacidad}/adjuntos/{adjunto}', [ReportesNovedadesIncapacidadesController::class, 'destroyAttachment'])->name('incapacidades.attachments.destroy');

        Route::get('/retiros', [ReportesNovedadesRetirosController::class, 'index'])->name('retiros');
        Route::get('/retiros/datatable', [ReportesNovedadesRetirosController::class, 'datatable'])->name('retiros.datatable');
        Route::get('/retiros/exportar', [ReportesNovedadesRetirosController::class, 'export'])->name('retiros.export');
        Route::get('/retiros/historial', [ReportesNovedadesRetirosController::class, 'historial'])->name('retiros.historial');
        Route::post('/retiros', [ReportesNovedadesRetirosController::class, 'store'])->name('retiros.store');
        Route::patch('/retiros/{retiro}', [ReportesNovedadesRetirosController::class, 'update'])->name('retiros.update');
        Route::patch('/retiros/{retiro}/review', [ReportesNovedadesRetirosController::class, 'review'])->name('retiros.review');
        Route::delete('/retiros/{retiro}', [ReportesNovedadesRetirosController::class, 'destroy'])->name('retiros.destroy');

        Route::get('/permisos', [ReportesNovedadesPermisosController::class, 'index'])->name('permisos');
        Route::get('/permisos/datatable', [ReportesNovedadesPermisosController::class, 'datatable'])->name('permisos.datatable');
        Route::get('/permisos/exportar', [ReportesNovedadesPermisosController::class, 'export'])->name('permisos.export');
        Route::get('/permisos/historial', [ReportesNovedadesPermisosController::class, 'historial'])->name('permisos.historial');
        // Carga masiva: plantilla, validación/alta y confirmación de cruces.
        Route::get('/permisos/plantilla-importacion', [ReportesNovedadesPermisosController::class, 'importTemplate'])->name('permisos.import-template');
        Route::post('/permisos/importar', [ReportesNovedadesPermisosController::class, 'import'])->name('permisos.import');
        Route::post('/permisos/importar/confirmar', [ReportesNovedadesPermisosController::class, 'importConfirm'])->name('permisos.import-confirm');
        Route::get('/permisos/importar/reporte/{token}', [ReportesNovedadesPermisosController::class, 'importReport'])->name('permisos.import-report');
        Route::post('/permisos', [ReportesNovedadesPermisosController::class, 'store'])->name('permisos.store');
        Route::patch('/permisos/{permiso}', [ReportesNovedadesPermisosController::class, 'update'])->name('permisos.update');
        Route::patch('/permisos/{permiso}/marca-gh', [ReportesNovedadesPermisosController::class, 'toggleMarcaGh'])->name('permisos.marca-gh');
        Route::patch('/permisos/{permiso}/review', [ReportesNovedadesPermisosController::class, 'review'])->name('permisos.review');
        Route::delete('/permisos/{permiso}', [ReportesNovedadesPermisosController::class, 'destroy'])->name('permisos.destroy');
    });
