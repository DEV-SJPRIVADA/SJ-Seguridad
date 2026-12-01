<?php

namespace App\Http\Requests\Calidad\Planeacion;

use App\Models\QualityPlanning\QualityPlanningDofa;
use App\Models\User;
use App\Services\Access\PlaneacionEstrategicaAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncPlaneacionDofaAssigneesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $dofa = $this->route('dofa');

        return $user !== null
            && $dofa instanceof QualityPlanningDofa
            && app(PlaneacionEstrategicaAccessService::class)->canManageDofaHeader($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $usersTable = (new User)->getTable();

        return [
            'assignees' => ['nullable', 'array'],
            'assignees.*.user_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists($usersTable, 'id')->where('is_active', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignees.*.user_id.exists' => 'Seleccione un usuario activo.',
            'assignees.*.user_id.distinct' => 'El mismo usuario no puede asignarse dos veces.',
        ];
    }

    /**
     * @return list<int>
     */
    public function userIds(): array
    {
        $ids = [];
        $assignees = $this->validated('assignees') ?? [];

        foreach ($assignees as $row) {
            if (! is_array($row)) {
                continue;
            }

            $ids[] = (int) $row['user_id'];
        }

        return array_values(array_unique($ids));
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('assignees') || $this->input('assignees') === null) {
            $this->merge(['assignees' => []]);
        }
    }
}
