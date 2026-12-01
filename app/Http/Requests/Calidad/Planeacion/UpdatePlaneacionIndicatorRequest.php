<?php

namespace App\Http\Requests\Calidad\Planeacion;

use App\Models\QualityPlanning\QualityPlanningIndicator;
use App\Services\Access\PlaneacionEstrategicaAccessService;
use Illuminate\Validation\Rule;

class UpdatePlaneacionIndicatorRequest extends StorePlaneacionIndicatorRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $indicator = $this->route('indicator');

        return $user !== null
            && $indicator instanceof QualityPlanningIndicator
            && app(PlaneacionEstrategicaAccessService::class)->canManageIndicator($user, $indicator);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $indicator = $this->route('indicator');
        $ignoreId = $indicator instanceof QualityPlanningIndicator ? $indicator->id : null;

        $rules['code'] = [
            'required',
            'string',
            'max:40',
            Rule::unique((new QualityPlanningIndicator)->getTable(), 'code')->ignore($ignoreId),
        ];

        return $rules;
    }
}
