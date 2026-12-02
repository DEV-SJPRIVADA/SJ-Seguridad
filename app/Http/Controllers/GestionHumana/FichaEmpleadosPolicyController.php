<?php

namespace App\Http\Controllers\GestionHumana;

use App\Http\Controllers\Controller;
use App\Models\EmployeeFichaOperationSetting;
use App\Services\Access\FichaEmpleadosAccessService;
use App\Services\GestionHumana\EmployeeFichaAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Interruptor de apertura de colas de Gestión Humana.
 *
 * Solo lo puede mover quien define la política (`ficha_empleados.policy`) o
 * quien administra usuarios; quien solo agrega empleados a la ficha no lo ve.
 */
class FichaEmpleadosPolicyController extends Controller
{
    public function __construct(
        private readonly FichaEmpleadosAccessService $fichaEmpleadosAccess,
        private readonly EmployeeFichaAuditLogService $auditLogService,
    ) {}

    /**
     * Guarda el parámetro y deja traza de quién lo cambió.
     */
    public function update(Request $request): RedirectResponse
    {
        abort_unless($this->fichaEmpleadosAccess->canConfigurePolicy($request->user()), 403);

        $validated = $request->validate([
            'queues_require_ficha' => ['required', 'boolean'],
        ]);

        $setting = EmployeeFichaOperationSetting::singleton();
        $before = (bool) $setting->queues_require_ficha;
        $after = (bool) $validated['queues_require_ficha'];

        if ($before !== $after) {
            $setting->queues_require_ficha = $after;
            $setting->updated_by = $request->user()?->id;
            $setting->save();

            // Traza del cambio de política: valor anterior y nuevo.
            $this->auditLogService->logModelChange(
                eventType: 'ficha_operation_setting',
                action: 'update',
                model: $setting,
                before: ['queues_require_ficha' => $before],
                after: ['queues_require_ficha' => $after],
            );
        }

        return redirect()
            ->route('gestion-humana.ficha-empleados.catalogs.index')
            ->with('status', $after
                ? 'Listo: las colas de cursos, acreditaciones y psicofísicos se abren al pasar a ficha.'
                : 'Listo: las colas se abren al marcar Contratado, como antes.');
    }
}
