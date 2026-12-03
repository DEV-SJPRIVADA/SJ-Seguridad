<x-app-layout>
    <x-slot name="header">
        @include('modules.matrices.partials.subnav', ['tabs' => $tabs, 'label' => $matrix->name])
    </x-slot>

    @php
        $isEdit = $submission !== null;
        $isPreview = $isPreview ?? false;

        // Valores iniciales del constructor solo aplican a un registro nuevo.
        $initialValues = $initialValues ?? [];

        $valueFor = function ($field) use ($values, $initialValues, $isEdit) {
            $value = $values->get($field->id);

            if ($value !== null) {
                return match ($field->type) {
                    'number', 'currency' => $value->value_number,
                    'date' => $value->value_date?->format('Y-m-d'),
                    'checkbox', 'table' => $value->value_json ?? [],
                    default => $value->value_text,
                };
            }

            return $isEdit ? null : ($initialValues[$field->field_key] ?? null);
        };

        $groupedFields = $fields->groupBy(fn ($field) => $field->section ?: 'General');

        // Estado que consume Alpine: valores actuales, condiciones, lookup y columnas de tabla.
        $alpineValues = [];
        $alpineConditions = [];
        $alpineLookupTargets = [];
        $lookupKey = null;

        foreach ($fields as $field) {
            $alpineValues[$field->field_key] = $valueFor($field);

            $condition = $field->showWhen();

            if ($condition !== null) {
                $alpineConditions[$field->field_key] = $condition;
            }

            $lookup = $field->lookup();

            if ($lookup === null) {
                continue;
            }

            if ($lookup['role'] === 'key') {
                $lookupKey = $field->field_key;
            }

            if ($lookup['role'] === 'fill') {
                $alpineLookupTargets[$field->field_key] = $lookup['attribute'];
            }
        }

        $alpineFields = $fields->map(fn ($field) => [
            'field_key' => $field->field_key,
            'type' => $field->type,
            'table_columns' => $field->tableColumns(),
            'min_rows' => (int) ($field->ruleSet()['min_rows'] ?? 0),
            'max_rows' => (int) ($field->ruleSet()['max_rows'] ?? 20),
        ])->values()->all();
    @endphp

    <div class="page-section matrices-page matrices-form-page">
        <div class="app-container">
            @if ($isPreview)
                <div class="matrices-builder__notice" role="status">
                    <x-lucide-eye width="18" height="18" aria-hidden="true" />
                    <p>Vista previa. Los datos no se guardan; sirve para revisar cómo verá el formulario quien lo diligencie.</p>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert--danger bottom-spaced" role="alert">
                    <p class="matrices-alert-line"><strong>Revisa el formulario:</strong></p>
                    @foreach ($errors->all() as $error)
                        <p class="matrices-alert-line">{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <header class="matrices-hero matrices-hero--compact">
                <div class="matrices-hero__copy">
                    <p class="matrices-hero__eyebrow">{{ $isPreview ? 'Vista previa' : ($isEdit ? 'Editar registro' : 'Nuevo registro') }}</p>
                    <h1 class="matrices-hero__title">{{ $isEdit ? $submission->folio : $matrix->name }}</h1>
                    <p class="matrices-hero__text">
                        {{ $isEdit ? 'Actualiza la información y guarda los cambios.' : 'Diligencia los campos y guarda el registro.' }}
                    </p>
                </div>

                <a href="{{ $isPreview
                    ? route('matrices.edit', ['module' => $module, 'matrix' => $matrix->id])
                    : ($isEdit
                        ? route('matrices.submissions.show', ['module' => $module, 'matrix' => $matrix->id, 'submission' => $submission->id])
                        : route('matrices.submissions.index', ['module' => $module, 'matrix' => $matrix->id])) }}" class="btn btn--secondary">
                    {{ $isPreview ? 'Volver al constructor' : 'Cancelar' }}
                </a>
            </header>

            <div
                x-data="matrixSubmissionForm({
                    fields: @js($alpineFields),
                    values: @js($alpineValues),
                    conditions: @js($alpineConditions),
                    lookupUrl: @js($isPreview ? null : $lookupUrl),
                    lookupKey: @js($lookupKey),
                    lookupTargets: @js($alpineLookupTargets),
                })"
            >
            <form
                method="POST"
                action="{{ $isEdit
                    ? route('matrices.submissions.update', ['module' => $module, 'matrix' => $matrix->id, 'submission' => $submission->id])
                    : route('matrices.submissions.store', ['module' => $module, 'matrix' => $matrix->id]) }}"
                enctype="multipart/form-data"
                class="matrices-form"
            >
                @csrf
                @if ($isEdit)
                    @method('PUT')
                @endif

                @foreach ($groupedFields as $section => $sectionFields)
                    <section class="panel matrices-form__section">
                        <div class="panel__header panel__header--compact">
                            <h2 class="matrices-panel-title">{{ $section }}</h2>
                        </div>
                        <div class="panel__body">
                            <div class="matrices-form-grid">
                                @foreach ($sectionFields as $field)
                                    @php
                                        $key = $field->field_key;
                                        $name = 'values['.$key.']';
                                        $current = old($name, $valueFor($field));
                                        $fieldAttachments = $attachments->get($field->id) ?? collect();
                                        $span = in_array((int) $field->col_span, [4, 6], true) ? (int) $field->col_span : 12;
                                    @endphp

                                    <div class="form-field matrices-form-grid__col matrices-form-grid__col--{{ $span }}">
                                        {{-- Campo condicional: si la condición no se cumple se quita del DOM,
                                             así no estorba la validación nativa ni envía valores. --}}
                                        <template x-if="isVisible(@js($key))">
                                        <div class="matrices-field-body">
                                        @switch($field->type)
                                            @case('textarea')
                                                <label class="form-label" for="field-{{ $key }}">
                                                    {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                </label>
                                                <textarea
                                                    id="field-{{ $key }}"
                                                    class="form-input @error('values.'.$key) form-input--error @enderror"
                                                    name="{{ $name }}"
                                                    rows="4"
                                                    maxlength="{{ (int) ($field->ruleSet()['max_length'] ?? 5000) }}"
                                                    placeholder="{{ $field->placeholder }}"
                                                    x-model="values[@js($key)]"
                                                    @if ($field->required) required @endif
                                                >{{ $current }}</textarea>
                                                @break

                                            @case('number')
                                            @case('currency')
                                                <label class="form-label" for="field-{{ $key }}">
                                                    {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                </label>
                                                <input
                                                    id="field-{{ $key }}"
                                                    type="number"
                                                    step="{{ $field->type === 'currency' ? '0.01' : 'any' }}"
                                                    class="form-input @error('values.'.$key) form-input--error @enderror"
                                                    name="{{ $name }}"
                                                    value="{{ $current }}"
                                                    placeholder="{{ $field->placeholder }}"
                                                    x-model="values[@js($key)]"
                                                    @if (isset($field->ruleSet()['min'])) min="{{ $field->ruleSet()['min'] }}" @endif
                                                    @if (isset($field->ruleSet()['max'])) max="{{ $field->ruleSet()['max'] }}" @endif
                                                    @if ($field->required) required @endif
                                                >
                                                @break

                                            @case('date')
                                                <label class="form-label" for="field-{{ $key }}">
                                                    {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                </label>
                                                <input
                                                    id="field-{{ $key }}"
                                                    type="date"
                                                    class="form-input @error('values.'.$key) form-input--error @enderror"
                                                    name="{{ $name }}"
                                                    value="{{ $current }}"
                                                    x-model="values[@js($key)]"
                                                    @if ($field->required) required @endif
                                                >
                                                @break

                                            @case('select')
                                                <label class="form-label" for="field-{{ $key }}">
                                                    {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                </label>
                                                <x-searchable-select
                                                    id="field-{{ $key }}"
                                                    :name="$name"
                                                    :options="collect($field->options ?? [])->map(fn ($option) => ['value' => (string) ($option['key'] ?? ''), 'label' => (string) ($option['label'] ?? '')])->values()->all()"
                                                    :value="$current"
                                                    :placeholder="$field->placeholder ?: 'Selecciona una opción'"
                                                    searchPlaceholder="Buscar opción…"
                                                    :required="$field->required"
                                                    :allowClear="! $field->required"
                                                    x-on:change="values[@js($key)] = $event.detail.value"
                                                />
                                                @break

                                            @case('radio')
                                                <fieldset class="matrices-choice">
                                                    <legend class="form-label">
                                                        {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                    </legend>
                                                    @foreach ($field->options ?? [] as $option)
                                                        <label class="matrices-choice__item">
                                                            <input
                                                                type="radio"
                                                                name="{{ $name }}"
                                                                value="{{ $option['key'] ?? '' }}"
                                                                @checked((string) $current === (string) ($option['key'] ?? ''))
                                                                x-model="values[@js($key)]"
                                                                @if ($field->required) required @endif
                                                            >
                                                            <span>{{ $option['label'] ?? '' }}</span>
                                                        </label>
                                                    @endforeach
                                                </fieldset>
                                                @break

                                            @case('checkbox')
                                                <fieldset class="matrices-choice">
                                                    <legend class="form-label">
                                                        {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                    </legend>
                                                    @php
                                                        $selected = is_array($current) ? $current : [];
                                                    @endphp
                                                    @foreach ($field->options ?? [] as $option)
                                                        <label class="matrices-choice__item">
                                                            <input
                                                                type="checkbox"
                                                                name="{{ $name }}[]"
                                                                value="{{ $option['key'] ?? '' }}"
                                                                @checked(in_array((string) ($option['key'] ?? ''), array_map('strval', $selected), true))
                                                                x-model="values[@js($key)]"
                                                            >
                                                            <span>{{ $option['label'] ?? '' }}</span>
                                                        </label>
                                                    @endforeach
                                                </fieldset>
                                                @break

                                            @case('file')
                                                <span class="form-label">
                                                    {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                </span>
                                                @if ($field->help)
                                                    <p class="matrices-help">{{ $field->help }}</p>
                                                @endif

                                                @if ($fieldAttachments->isNotEmpty())
                                                    <ul class="matrices-attachments">
                                                        @foreach ($fieldAttachments as $attachment)
                                                            <li class="matrices-attachments__item">
                                                                <span class="matrices-attachments__name">{{ $attachment->original_name }}</span>
                                                                <span class="matrices-muted">{{ $attachment->humanSize() }}</span>
                                                                <a href="{{ route('matrices.attachments.download', ['module' => $module, 'matrix' => $matrix->id, 'attachment' => $attachment->id]) }}" class="matrices-link">Descargar</a>
                                                                <button
                                                                    type="submit"
                                                                    form="attachment-delete-{{ $attachment->id }}"
                                                                    class="matrices-link matrices-link--danger"
                                                                    onclick="return confirm('¿Eliminar el archivo {{ $attachment->original_name }}?');"
                                                                >
                                                                    Eliminar
                                                                </button>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif

                                                <input
                                                    id="field-{{ $key }}"
                                                    type="file"
                                                    class="form-input matrices-file-input"
                                                    name="files[{{ $key }}][]"
                                                    multiple
                                                    @if ($field->required && $fieldAttachments->isEmpty()) required @endif
                                                >
                                                <p class="matrices-help">Máximo 10 archivos por campo, 10 MB por archivo.</p>
                                                @break

                                            @case('signature')
                                                <div
                                                    class="matrices-signature"
                                                    x-data="matrixSignaturePad({
                                                        fieldKey: @js($key),
                                                        profileUri: @js($profileSignatureUri),
                                                        existingUrl: @js($fieldAttachments->first() ? route('matrices.attachments.preview', ['module' => $module, 'matrix' => $matrix->id, 'attachment' => $fieldAttachments->first()->id]) : ''),
                                                        required: @js((bool) $field->required),
                                                        mode: @js(old('signature_mode.'.$key, '')),
                                                    })"
                                                >
                                                    <span class="form-label">
                                                        {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                    </span>

                                                    <input type="hidden" :name="'signature_mode[' + fieldKey + ']'" x-model="mode">
                                                    <input type="hidden" :name="'signature_canvas[' + fieldKey + ']'" x-model="dataUrl">

                                                    <div class="matrices-signature__choices">
                                                        <button type="button" class="btn btn--secondary btn--sm" @click="startDraw()" :class="{ 'is-active': mode === 'draw' }">
                                                            Dibujar firma
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn--secondary btn--sm"
                                                            @click="useProfile()"
                                                            :class="{ 'is-active': mode === 'profile' }"
                                                            :disabled="! profileUri"
                                                            :title="profileUri ? 'Usar la firma de tu perfil' : 'No tienes firma registrada en tu perfil'"
                                                        >
                                                            Usar firma del perfil
                                                        </button>
                                                        <button type="button" class="btn btn--secondary btn--sm" @click="clearCanvas()">Limpiar</button>
                                                    </div>

                                                    <div class="matrices-signature__existing" x-show="existingUrl && ! hasSignature && ! dataUrl">
                                                        <img :src="existingUrl" alt="Firma registrada" class="matrices-signature__image">
                                                        <span class="matrices-muted">Firma actual del registro. Dibuja o elige otra para reemplazarla.</span>
                                                    </div>

                                                    <div class="matrices-signature__canvas-wrap" x-show="mode === 'draw'" x-cloak>
                                                        <canvas
                                                            class="matrices-signature__canvas"
                                                            @pointerdown.prevent="begin($event)"
                                                            @pointermove.prevent="move($event)"
                                                            @pointerup.prevent="end()"
                                                            @pointerleave="end()"
                                                        ></canvas>
                                                        <span class="matrices-help">Firma con el mouse o el dedo.</span>
                                                    </div>

                                                    <div class="matrices-signature__profile" x-show="mode === 'profile' && profileUri" x-cloak>
                                                        <img :src="profileUri" alt="Firma del perfil" class="matrices-signature__image">
                                                    </div>
                                                </div>
                                                @break

                                            @case('table')
                                                {{-- Filas repetibles: Alpine agrega/quita filas y el POST viaja como values[key][i][columna] --}}
                                                @php
                                                    $tableColumns = $field->tableColumns();
                                                    $minRows = (int) ($field->ruleSet()['min_rows'] ?? 0);
                                                    $maxRows = (int) ($field->ruleSet()['max_rows'] ?? 20);
                                                @endphp

                                                <span class="form-label">
                                                    {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                </span>

                                                {{-- Filas repetibles: Alpine agrega/quita filas y el POST viaja como values[key][i][columna] --}}
                                                <div class="matrices-table-field">                                                    <table class="matrices-table-field__table">
                                                        <thead>
                                                            <tr>
                                                                @foreach ($tableColumns as $column)
                                                                    <th>
                                                                        {{ $column['label'] }}@if ($column['required'])<span class="matrices-required">*</span>@endif
                                                                    </th>
                                                                @endforeach
                                                                <th class="matrices-table-field__actions-col">Acciones</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <template x-for="(row, rowIndex) in (rows[@js($key)] || [])" :key="rowIndex">
                                                                <tr>
                                                                    @foreach ($tableColumns as $column)
                                                                        <td>
                                                                            <input
                                                                                type="{{ $column['type'] === 'number' ? 'number' : ($column['type'] === 'date' ? 'date' : 'text') }}"
                                                                                class="form-input"
                                                                                :name="`values[{{ $key }}][${rowIndex}][{{ $column['key'] }}]`"
                                                                                x-model="row[@js($column['key'])]"
                                                                                maxlength="160"
                                                                                @if ($column['required']) required @endif
                                                                            >
                                                                        </td>
                                                                    @endforeach
                                                                    <td class="matrices-table-field__actions-col">
                                                                        <button type="button" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger" title="Quitar fila" aria-label="Quitar fila" @click="removeRow(@js($key), rowIndex)" x-show="(rows[@js($key)] || []).length > {{ max(1, $minRows) }}">
                                                                            <x-lucide-x width="16" height="16" aria-hidden="true" />
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            </template>
                                                        </tbody>
                                                    </table>

                                                    <div class="matrices-table-field__foot">
                                                        <button type="button" class="btn btn--secondary btn--sm" @click="addRow(@js($key))" x-show="(rows[@js($key)] || []).length < {{ $maxRows }}">
                                                            <x-lucide-plus width="14" height="14" aria-hidden="true" />
                                                            Agregar fila
                                                        </button>
                                                        <span class="matrices-muted" x-text="`${(rows[@js($key)] || []).length} fila(s) · máximo {{ $maxRows }}`"></span>
                                                    </div>
                                                </div>
                                                @break

                                            @default
                                                <label class="form-label" for="field-{{ $key }}">
                                                    {{ $field->label }}@if ($field->required)<span class="matrices-required">*</span>@endif
                                                </label>
                                                <input
                                                    id="field-{{ $key }}"
                                                    type="text"
                                                    class="form-input @error('values.'.$key) form-input--error @enderror"
                                                    name="{{ $name }}"
                                                    value="{{ $current }}"
                                                    maxlength="{{ (int) ($field->ruleSet()['max_length'] ?? 500) }}"
                                                    placeholder="{{ $field->placeholder }}"
                                                    x-model="values[@js($key)]"
                                                    @if ($lookupKey === $key) @blur="lookup()" @endif
                                                    @if ($field->required) required @endif
                                                >
                                                @if ($lookupKey === $key)
                                                    <p class="matrices-help">
                                                        <span x-show="lookupState === 'loading'">Consultando la Ficha…</span>
                                                        <span x-show="lookupState === 'done'" x-text="lookupMessage" x-cloak></span>
                                                        <span x-show="lookupState === 'empty' || lookupState === 'error'" x-text="lookupMessage" class="matrices-help--danger" x-cloak></span>
                                                        <span x-show="lookupState === 'idle'">Al escribir la cédula se completan los datos de la Ficha.</span>
                                                    </p>
                                                @endif
                                        @endswitch

                                        @if ($field->help && $field->type !== 'file')
                                            <p class="matrices-help">{{ $field->help }}</p>
                                        @endif

                                        @error('values.'.$key)
                                            <p class="matrices-error">{{ $message }}</p>
                                        @enderror
                                        @error('files.'.$key)
                                            <p class="matrices-error">{{ $message }}</p>
                                        @enderror
                                        @error('signature_canvas.'.$key)
                                            <p class="matrices-error">{{ $message }}</p>
                                        @enderror
                                        </div>
                                        </template>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </section>
                @endforeach

                <div class="matrices-form__actions">
                    <a href="{{ $isPreview
                        ? route('matrices.edit', ['module' => $module, 'matrix' => $matrix->id])
                        : ($isEdit
                            ? route('matrices.submissions.show', ['module' => $module, 'matrix' => $matrix->id, 'submission' => $submission->id])
                            : route('matrices.submissions.index', ['module' => $module, 'matrix' => $matrix->id])) }}" class="btn btn--secondary">
                        {{ $isPreview ? 'Cerrar vista previa' : 'Cancelar' }}
                    </a>
                    @unless ($isPreview)
                        <button type="submit" class="btn btn--primary">
                            {{ $isEdit ? 'Guardar cambios' : 'Guardar registro' }}
                        </button>
                    @endunless
                </div>
            </form>
            </div>

            @if ($isEdit)
                @foreach ($attachments->flatten() as $attachment)
                    <form
                        id="attachment-delete-{{ $attachment->id }}"
                        method="POST"
                        action="{{ route('matrices.attachments.destroy', ['module' => $module, 'matrix' => $matrix->id, 'attachment' => $attachment->id]) }}"
                        hidden
                    >
                        @csrf
                        @method('DELETE')
                    </form>
                @endforeach
            @endif
        </div>
    </div>
</x-app-layout>
