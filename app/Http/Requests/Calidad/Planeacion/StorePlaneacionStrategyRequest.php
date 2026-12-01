<?php

namespace App\Http\Requests\Calidad\Planeacion;

use App\Models\QualityPlanning\QualityPlanningObjective;
use App\Models\QualityPlanning\QualityPlanningStrategy;
use App\Services\Access\PlaneacionEstrategicaAccessService;
use Illuminate\Foundation\Http\FormRequest;

class StorePlaneacionStrategyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $access = app(PlaneacionEstrategicaAccessService::class);
        $objective = $this->route('objective');
        if ($objective instanceof QualityPlanningObjective) {
            return $access->canAddStrategyToObjective($user, $objective);
        }

        $strategy = $this->route('strategy');
        if ($strategy instanceof QualityPlanningStrategy) {
            return $access->canManageContribution($user, $strategy->created_by_user_id !== null ? (int) $strategy->created_by_user_id : null);
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'responsible' => ['nullable', 'string', 'max:160'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'progress' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Escriba la estrategia.',
            'ends_on.after_or_equal' => 'La fecha final debe ser igual o posterior al inicio.',
            'progress.min' => 'El avance debe estar entre 0 y 100.',
            'progress.max' => 'El avance debe estar entre 0 y 100.',
        ];
    }
}
