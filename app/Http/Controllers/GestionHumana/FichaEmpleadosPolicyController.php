<?php

namespace App\Http\Controllers\GestionHumana;

use App\Http\Controllers\Controller;
use App\Models\EmployeeFichaOperationSetting;
use App\Services\Access\FichaEmpleadosAccessService;
use App\Services\GestionHumana\EmployeeFichaAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Parámetros de operación de Ficha (colas y carta de contratación).
 *
 * Solo los mueve quien define la política (`ficha_empleados.policy`) o
 * quien administra usuarios; quien solo agrega empleados a la ficha no los ve.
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
            'contract_requires_complete_ficha' => ['required', 'boolean'],
        ]);

        $setting = EmployeeFichaOperationSetting::singleton();
        $before = [
            'queues_require_ficha' => (bool) $setting->queues_require_ficha,
            'contract_requires_complete_ficha' => (bool) $setting->contract_requires_complete_ficha,
        ];
        $after = [
            'queues_require_ficha' => (bool) $validated['queues_require_ficha'],
            'contract_requires_complete_ficha' => (bool) $validated['contract_requires_complete_ficha'],
        ];

        if ($before !== $after) {
            $setting->queues_require_ficha = $after['queues_require_ficha'];
            $setting->contract_requires_complete_ficha = $after['contract_requires_complete_ficha'];
            $setting->updated_by = $request->user()?->id;
            $setting->save();

            // Traza del cambio de política: valor anterior y nuevo de ambos interruptores.
            $this->auditLogService->logModelChange(
                eventType: 'ficha_operation_setting',
                action: 'update',
                model: $setting,
                before: $before,
                after: $after,
            );
        }

        return redirect()
            ->route('gestion-humana.ficha-empleados.catalogs.index')
            ->with('status', $this->statusMessage($after));
    }

    /**
     * @param  array{queues_require_ficha: bool, contract_requires_complete_ficha: bool}  $after
     */
    private function statusMessage(array $after): string
    {
        $queues = $after['queues_require_ficha']
            ? 'Las colas se abren al pasar a ficha.'
            : 'Las colas se abren al marcar Contratado.';

        $contract = $after['contract_requires_complete_ficha']
            ? 'La carta de Pendientes exige ficha completa y, al generarla, pasa a En ficha.'
            : 'Gestionar empleado pasa a En ficha de inmediato.';

        return 'Listo: '.$queues.' '.$contract;
    }
}
