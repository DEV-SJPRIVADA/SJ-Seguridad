<?php

namespace App\Http\Controllers\Calidad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Calidad\Planeacion\StorePlaneacionDofaItemRequest;
use App\Http\Requests\Calidad\Planeacion\StorePlaneacionDofaRequest;
use App\Http\Requests\Calidad\Planeacion\StorePlaneacionObjectiveRequest;
use App\Http\Requests\Calidad\Planeacion\StorePlaneacionStrategyRequest;
use App\Http\Requests\Calidad\Planeacion\SyncPlaneacionDofaAssigneesRequest;
use App\Models\QualityPlanning\QualityPlanningDofa;
use App\Models\QualityPlanning\QualityPlanningDofaItem;
use App\Models\QualityPlanning\QualityPlanningObjective;
use App\Models\QualityPlanning\QualityPlanningStrategy;
use App\Models\User;
use App\Services\Access\PlaneacionEstrategicaAccessService;
use App\Services\Calidad\Planeacion\PlaneacionDofaAssignmentService;
use App\Services\Calidad\Planeacion\PlaneacionEstrategiaService;
use App\Traits\HasPlaneacionTabs;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pestaña Estrategia: un DOFA institucional compartido; cada director diligencia su aporte.
 */
class PlaneacionEstrategiaController extends Controller
{
    use HasPlaneacionTabs;

    /**
     * @var list<string>
     */
    private const SHOW_TABS = ['dofa', 'objetivos', 'estrategias'];

    public function __construct(
        private readonly PlaneacionEstrategicaAccessService $access,
        private readonly PlaneacionEstrategiaService $estrategia,
        private readonly PlaneacionDofaAssignmentService $assignments,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeView();
        $actor = $this->actor();

        $status = (string) $request->string('status')->toString();

        $query = QualityPlanningDofa::query()
            ->withCount(['objectives', 'items'])
            ->with(['objectives.strategies'])
            ->orderByDesc('starts_on')
            ->orderByDesc('id');

        if (! $this->access->canViewAll($actor)) {
            $query->where(function (Builder $inner) use ($actor): void {
                $inner->where('created_by_user_id', $actor->id)
                    ->orWhereHas('assignees', fn (Builder $assignees) => $assignees->where('user_id', $actor->id));
            });
        }

        if ($status === 'archived') {
            $query->whereNotNull('archived_at');
        } elseif ($status !== '') {
            $query->whereNull('archived_at')->where('status', $status);
        } else {
            $query->whereNull('archived_at');
        }

        return view('areas.calidad.planeacion.estrategia.index', [
            'subTabs' => $this->getPlaneacionSubTabs('estrategia'),
            'dofas' => $query->get(),
            'status' => $status,
            'statusOptions' => [
                ['value' => '', 'label' => 'Todos'],
                ['value' => QualityPlanningDofa::STATUS_DRAFT, 'label' => 'Borrador'],
                ['value' => QualityPlanningDofa::STATUS_ACTIVE, 'label' => 'Vigente'],
                ['value' => 'archived', 'label' => 'Archivados'],
            ],
            'canCreate' => $this->access->canCreateDofa($actor),
        ]);
    }

    public function storeDofa(StorePlaneacionDofaRequest $request): RedirectResponse
    {
        $dofa = $this->estrategia->createDofa(
            $request->user(),
            $request->validated(),
            $request->quadrants(),
        );

        return redirect()
            ->route('calidad.planeacion.estrategia.show', ['dofa' => $dofa, 'tab' => 'dofa'])
            ->with('status', 'DOFA creado. Compártalo a los directores para que diligencien su aporte.');
    }

    public function show(Request $request, QualityPlanningDofa $dofa): View
    {
        $actor = $this->actor();
        abort_unless($this->access->canViewDofa($actor, $dofa), 403);

        $requestedContributor = $request->filled('contributor') ? (int) $request->integer('contributor') : null;
        $contributorId = $this->access->contributionFilterUserId($actor, $requestedContributor);
        $canViewAll = $this->access->canViewAll($actor);
        $canFill = $this->access->canFillDofa($actor, $dofa);
        $canManageHeader = $this->access->canManageDofaHeader($actor);

        $dofa->load([
            'createdBy',
            'assignees.user',
            'items' => function ($query) use ($contributorId): void {
                if ($contributorId !== null) {
                    $query->where('created_by_user_id', $contributorId);
                }
            },
            'items.createdBy',
            'objectives' => function ($query) use ($contributorId): void {
                if ($contributorId !== null) {
                    $query->where('created_by_user_id', $contributorId);
                }
            },
            'objectives.createdBy',
            'objectives.strategies' => function ($query) use ($contributorId): void {
                if ($contributorId !== null) {
                    $query->where('created_by_user_id', $contributorId);
                }
            },
            'objectives.strategies.createdBy',
        ]);

        $requestedTab = (string) $request->string('tab')->toString();
        $activeTab = in_array($requestedTab, self::SHOW_TABS, true) ? $requestedTab : 'dofa';

        $strategiesCount = $dofa->objectives->sum(fn (QualityPlanningObjective $objective): int => $objective->strategies->count());

        return view('areas.calidad.planeacion.estrategia.show', [
            'subTabs' => $this->getPlaneacionSubTabs('estrategia'),
            'dofa' => $dofa,
            'itemsByQuadrant' => $dofa->itemsByQuadrant(),
            'quadrants' => QualityPlanningDofaItem::QUADRANTS,
            'activeTab' => $activeTab,
            'objectivesCount' => $dofa->objectives->count(),
            'strategiesCount' => $strategiesCount,
            'canFill' => $canFill,
            'canManageHeader' => $canManageHeader,
            'canViewAll' => $canViewAll,
            'contributorId' => $contributorId,
            'contributorOptions' => $canViewAll ? $this->contributorOptions($dofa) : [],
            'showAuthor' => $canViewAll && $contributorId === null,
            'shareUsers' => $canManageHeader ? $this->shareUserOptions() : [],
            'queryBase' => array_filter([
                'tab' => $activeTab,
                'contributor' => $contributorId,
            ], fn ($value) => $value !== null && $value !== ''),
        ]);
    }

    public function updateDofa(StorePlaneacionDofaRequest $request, QualityPlanningDofa $dofa): RedirectResponse
    {
        abort_if($dofa->isArchived(), 403);

        $this->estrategia->updateDofa($request->user(), $dofa, $request->validated());

        return redirect()
            ->route('calidad.planeacion.estrategia.show', ['dofa' => $dofa, 'tab' => 'dofa'])
            ->with('status', 'DOFA actualizado.');
    }

    public function share(SyncPlaneacionDofaAssigneesRequest $request, QualityPlanningDofa $dofa): RedirectResponse
    {
        abort_if($dofa->isArchived(), 403);

        $this->assignments->sync($dofa, $request->userIds(), (int) auth()->id());

        return redirect()
            ->back()
            ->with('status', 'Directores del DOFA actualizados.');
    }

    public function storeDofaItem(StorePlaneacionDofaItemRequest $request, QualityPlanningDofa $dofa): RedirectResponse
    {
        abort_unless($this->access->canFillDofa($this->actor(), $dofa), 403);
        abort_if($dofa->isArchived(), 403);

        $this->estrategia->createDofaItem(
            $this->actor(),
            $dofa,
            (string) $request->validated('quadrant'),
            (string) $request->validated('description'),
        );

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParams($dofa, 'dofa'))
            ->with('status', 'Línea agregada a la matriz.');
    }

    public function destroyDofaItem(QualityPlanningDofaItem $item): RedirectResponse
    {
        $actor = $this->actor();
        abort_unless($this->access->canManageContribution($actor, $item->created_by_user_id !== null ? (int) $item->created_by_user_id : null), 403);
        abort_if($item->dofa?->isArchived(), 403);

        $dofaId = (int) $item->dofa_id;
        $this->estrategia->deleteDofaItem($actor, $item);

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParamsById($dofaId, 'dofa'))
            ->with('status', 'Línea eliminada de la matriz.');
    }

    public function activateDofa(QualityPlanningDofa $dofa): RedirectResponse
    {
        abort_unless($this->access->canManageDofaHeader($this->actor()), 403);
        abort_if($dofa->isArchived(), 403);

        $this->estrategia->activateDofa($this->actor(), $dofa);

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $dofa)
            ->with('status', 'DOFA marcado como vigente.');
    }

    public function archiveDofa(QualityPlanningDofa $dofa): RedirectResponse
    {
        abort_unless($this->access->canManageDofaHeader($this->actor()), 403);
        abort_if($dofa->isArchived(), 403);

        $this->estrategia->archiveDofa($this->actor(), $dofa);

        return redirect()
            ->route('calidad.planeacion.estrategia')
            ->with('status', 'DOFA archivado. Sus objetivos y estrategias se conservan.');
    }

    public function storeObjective(StorePlaneacionObjectiveRequest $request, QualityPlanningDofa $dofa): RedirectResponse
    {
        abort_unless($this->access->canFillDofa($this->actor(), $dofa), 403);
        abort_if($dofa->isArchived(), 403);

        $this->estrategia->createObjective($request->user(), $dofa, $request->validated());

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParams($dofa, 'objetivos'))
            ->with('status', 'Objetivo agregado.');
    }

    public function updateObjective(StorePlaneacionObjectiveRequest $request, QualityPlanningObjective $objective): RedirectResponse
    {
        abort_unless($this->access->canManageContribution($this->actor(), $objective->created_by_user_id !== null ? (int) $objective->created_by_user_id : null), 403);
        abort_if($objective->dofa?->isArchived(), 403);

        $this->estrategia->updateObjective($request->user(), $objective, $request->validated());

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParamsById((int) $objective->dofa_id, 'objetivos'))
            ->with('status', 'Objetivo actualizado.');
    }

    public function destroyObjective(QualityPlanningObjective $objective): RedirectResponse
    {
        abort_unless($this->access->canManageContribution($this->actor(), $objective->created_by_user_id !== null ? (int) $objective->created_by_user_id : null), 403);
        abort_if($objective->dofa?->isArchived(), 403);

        $dofaId = (int) $objective->dofa_id;
        $this->estrategia->deleteObjective($this->actor(), $objective);

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParamsById($dofaId, 'objetivos'))
            ->with('status', 'Objetivo eliminado junto con sus estrategias.');
    }

    public function storeStrategy(StorePlaneacionStrategyRequest $request, QualityPlanningObjective $objective): RedirectResponse
    {
        abort_unless($this->access->canAddStrategyToObjective($this->actor(), $objective), 403);
        abort_if($objective->dofa?->isArchived(), 403);

        $this->estrategia->createStrategy($request->user(), $objective, $request->validated());

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParamsById((int) $objective->dofa_id, 'estrategias'))
            ->with('status', 'Estrategia agregada.');
    }

    public function updateStrategy(StorePlaneacionStrategyRequest $request, QualityPlanningStrategy $strategy): RedirectResponse
    {
        abort_unless($this->access->canManageContribution($this->actor(), $strategy->created_by_user_id !== null ? (int) $strategy->created_by_user_id : null), 403);
        abort_if($strategy->objective?->dofa?->isArchived(), 403);

        $this->estrategia->updateStrategy($request->user(), $strategy, $request->validated());

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParamsById((int) $strategy->objective?->dofa_id, 'estrategias'))
            ->with('status', 'Estrategia actualizada.');
    }

    public function destroyStrategy(QualityPlanningStrategy $strategy): RedirectResponse
    {
        abort_unless($this->access->canManageContribution($this->actor(), $strategy->created_by_user_id !== null ? (int) $strategy->created_by_user_id : null), 403);
        abort_if($strategy->objective?->dofa?->isArchived(), 403);

        $dofaId = (int) $strategy->objective?->dofa_id;
        $this->estrategia->deleteStrategy($this->actor(), $strategy);

        return redirect()
            ->route('calidad.planeacion.estrategia.show', $this->showParamsById($dofaId, 'estrategias'))
            ->with('status', 'Estrategia eliminada.');
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function authorizeView(): void
    {
        abort_unless($this->access->canViewEstrategia($this->actor()), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function showParams(QualityPlanningDofa $dofa, string $tab): array
    {
        return $this->showParamsById((int) $dofa->id, $tab);
    }

    /**
     * @return array<string, mixed>
     */
    private function showParamsById(int $dofaId, string $tab): array
    {
        $params = ['dofa' => $dofaId, 'tab' => $tab];
        $contributor = request()->query('contributor');
        if ($contributor !== null && $contributor !== '') {
            $params['contributor'] = $contributor;
        }

        return $params;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function contributorOptions(QualityPlanningDofa $dofa): array
    {
        $options = [['value' => '', 'label' => 'Todos']];
        $names = [];

        foreach ($dofa->assignees as $assignee) {
            $user = $assignee->user;
            if ($user instanceof User) {
                $names[(int) $user->id] = (string) $user->name;
            }
        }

        if ($dofa->created_by_user_id) {
            $creator = $dofa->createdBy()->first();
            if ($creator instanceof User) {
                $names[(int) $creator->id] = (string) $creator->name;
            }
        }

        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($names as $id => $name) {
            $options[] = ['value' => (string) $id, 'label' => $name];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function shareUserOptions(): array
    {
        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'value' => (string) $user->id,
                'label' => (string) $user->name,
            ])
            ->all();
    }
}
