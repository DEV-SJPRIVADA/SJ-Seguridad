<?php

namespace App\Http\Requests\GestionHumana;

use App\Models\PayrollCatalogItem;
use App\Services\GestionHumana\EmployeeFichaCatalogService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePayrollCatalogItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ficha_empleados.manage') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = (string) $this->route('type');
        $item = $this->route('item');
        $itemId = $item instanceof PayrollCatalogItem ? $item->id : (int) $item;

        $rules = [
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('payroll_catalog_items', 'code')
                    ->where('catalog_type', $type)
                    ->ignore($itemId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ];

        // Solo los centros de trabajo se clasifican por Grupo.
        if ($type === PayrollCatalogItem::TYPE_WORK_CENTER) {
            $rules['commercial_client_group_id'] = [
                'nullable',
                'integer',
                Rule::exists('commercial_client_groups', 'id')->where('is_active', true),
            ];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => trim((string) $this->input('code')),
            'name' => trim((string) $this->input('name')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $type = (string) $this->route('type');

            if (! app(EmployeeFichaCatalogService::class)->isValidType($type)) {
                $validator->errors()->add('type', 'Tipo de catalogo no valido.');
            }
        });
    }
}
