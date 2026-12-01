<?php

namespace App\Http\Requests\Calidad\Planeacion;

use App\Models\QualityPlanning\QualityPlanningDofa;
use App\Models\QualityPlanning\QualityPlanningObjective;
use App\Services\Access\PlaneacionEstrategicaAccessService;
use Illuminate\Foundation\Http\FormRequest;

class StorePlaneacionObjectiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $access = app(PlaneacionEstrategicaAccessService::class);
        $dofa = $this->route('dofa');
        if ($dofa instanceof QualityPlanningDofa) {
            return $access->canFillDofa($user, $dofa);
        }

        $objective = $this->route('objective');
        if ($objective instanceof QualityPlanningObjective) {
            return $access->canManageContribution($user, $objective->created_by_user_id !== null ? (int) $objective->created_by_user_id : null);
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
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Escriba el objetivo.',
            'ends_on.after_or_equal' => 'La fecha final debe ser igual o posterior al inicio.',
        ];
    }
}
