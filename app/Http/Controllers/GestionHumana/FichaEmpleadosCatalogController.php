<?php

namespace App\Http\Controllers\GestionHumana;

use App\Http\Controllers\Controller;
use App\Http\Requests\GestionHumana\StorePayrollCatalogItemRequest;
use App\Http\Requests\GestionHumana\UpdatePayrollCatalogItemRequest;
use App\Models\EmployeeFichaOperationSetting;
use App\Models\PayrollCatalogItem;
use App\Services\Access\FichaEmpleadosAccessService;
use App\Services\GestionHumana\EmployeeFichaCatalogService;
use App\Traits\HasFichaEmpleadosTabs;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FichaEmpleadosCatalogController extends Controller
{
    use HasFichaEmpleadosTabs;

    public function __construct(
        private readonly FichaEmpleadosAccessService $fichaEmpleadosAccess,
        private readonly EmployeeFichaCatalogService $catalogService,
    ) {}

    public function index(): View
    {
        abort_unless(
            $this->fichaEmpleadosAccess->canManage(auth()->user())
            || $this->fichaEmpleadosAccess->canConfigurePolicy(auth()->user()),
            403
        );

        $canManage = $this->fichaEmpleadosAccess->canManage(auth()->user());

        return view('areas.gestion_humana.ficha-empleados.catalogs.index', [
            // Quien solo define la apertura de colas no ve los catálogos de nómina.
            'catalogs' => $canManage ? $this->catalogService->catalogsForAdmin() : [],
            'canManage' => $canManage,
            'canConfigurePolicy' => $this->fichaEmpleadosAccess->canConfigurePolicy(auth()->user()),
            'queuesRequireFicha' => EmployeeFichaOperationSetting::queuesRequireFicha(),
            'contractRequiresCompleteFicha' => EmployeeFichaOperationSetting::contractRequiresCompleteFicha(),
            'subTabs' => $this->getFichaEmpleadosSubTabs('catalogos'),
        ]);
    }

    public function store(StorePayrollCatalogItemRequest $request, string $type): RedirectResponse
    {
        $this->authorizeManage();
        abort_unless($this->catalogService->isValidType($type), 404);

        PayrollCatalogItem::query()->create([
            'catalog_type' => $type,
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
            'commercial_client_group_id' => $this->groupFromRequest($request, $type),
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => (int) ($request->input('sort_order') ?? 0),
        ]);

        return redirect()
            ->route('gestion-humana.ficha-empleados.catalogs.index', ['catalog' => $type])
            ->with('status', 'Catalogo actualizado correctamente.');
    }

    public function update(UpdatePayrollCatalogItemRequest $request, string $type, PayrollCatalogItem $item): RedirectResponse
    {
        $this->authorizeManage();
        abort_unless($this->catalogService->isValidType($type), 404);
        abort_unless($item->catalog_type === $type, 404);

        $item->update([
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
            'commercial_client_group_id' => $this->groupFromRequest($request, $type),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($request->input('sort_order') ?? $item->sort_order ?? 0),
        ]);

        return redirect()
            ->route('gestion-humana.ficha-empleados.catalogs.index', ['catalog' => $type])
            ->with('status', 'Registro de catalogo actualizado.');
    }

    public function destroy(string $type, PayrollCatalogItem $item): RedirectResponse
    {
        $this->authorizeManage();
        abort_unless($this->catalogService->isValidType($type), 404);
        abort_unless($item->catalog_type === $type, 404);

        $item->delete();

        return redirect()
            ->route('gestion-humana.ficha-empleados.catalogs.index', ['catalog' => $type])
            ->with('status', 'Registro eliminado del catalogo.');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->fichaEmpleadosAccess->canManage(auth()->user()), 403);
    }

    /**
     * Grupo enviado desde el formulario: solo aplica al catálogo de centros de trabajo.
     */
    private function groupFromRequest(Request $request, string $type): ?int
    {
        if ($type !== PayrollCatalogItem::TYPE_WORK_CENTER) {
            return null;
        }

        $value = $request->input('commercial_client_group_id');

        return $value === null || $value === '' ? null : (int) $value;
    }
}
