<?php

namespace App\Http\Controllers\GestionHumana;

use App\Http\Controllers\Controller;
use App\Http\Requests\GestionHumana\ReportesNovedades\CheckNovedadOverlapRequest;
use App\Http\Requests\GestionHumana\ReportesNovedades\LookupFichaRequest;
use App\Services\Access\ReportesNovedadesAccessService;
use App\Services\GestionHumana\NovedadesOverlapService;
use App\Services\GestionHumana\ReportesNovedadesFichaLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportesNovedadesController extends Controller
{
    public function __construct(
        private readonly ReportesNovedadesAccessService $access,
        private readonly ReportesNovedadesFichaLookupService $fichaLookup,
        private readonly NovedadesOverlapService $overlaps,
    ) {}

    public function index(Request $request): RedirectResponse
    {
        abort_unless($this->access->canViewReportesNovedadesBoard(auth()->user()), 403);

        $firstTab = $this->access->visibleTabsFor(auth()->user())[0] ?? null;

        abort_unless($firstTab !== null, 403);

        return redirect()->route(
            'gestion-humana.reportes-novedades.'.$firstTab,
            $request->query()
        );
    }

    public function lookup(LookupFichaRequest $request): JsonResponse
    {
        $result = $this->fichaLookup->lookupByDocument(
            (string) $request->validated('document_number')
        );

        return response()->json($result);
    }

    /**
     * Chequeo en vivo de cruces entre novedades para el modal de confirmación de alta.
     * Devuelve las novedades de otras hojas que comparten al menos un día con el rango.
     */
    public function overlaps(CheckNovedadOverlapRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $conflicts = $this->overlaps->findOverlaps(
            (string) $validated['document_number'],
            (string) $validated['fecha_inicio'],
            $validated['fecha_fin'] ?? null,
            (string) $validated['sheet'],
        );

        return response()->json([
            'has_conflicts' => $conflicts !== [],
            'conflicts' => array_map(
                static fn (array $conflict): array => [
                    'sheet' => $conflict['sheet'],
                    'sheet_label' => $conflict['sheet_label'],
                    'id' => $conflict['id'],
                    'detail' => $conflict['detail'],
                ],
                $conflicts,
            ),
        ]);
    }
}
