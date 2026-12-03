/**
 * Constructor visual de matrices dinámicas.
 *
 * El servidor solo recibe el JSON final en el input `fields`; toda la
 * edición (agregar, ordenar, opciones y reglas por campo) ocurre aquí.
 * Las claves `field_key` las emite el backend al guardar, por eso los campos
 * nuevos llegan sin clave y se conservan las existentes al editar.
 */
const OPTION_TYPES = ['select', 'radio', 'checkbox'];
const FULL_WIDTH_TYPES = ['textarea', 'file', 'signature', 'table'];
const TABLE_COLUMN_TYPES = ['text', 'number', 'date', 'select'];
const LOOKUP_TYPES = ['text', 'number', 'textarea'];

let keySeed = 0;

function nextKey() {
    keySeed += 1;

    return `draft_${Date.now()}_${keySeed}`;
}

function normalizeOption(option) {
    if (typeof option === 'string') {
        return { key: '', label: option };
    }

    return {
        key: option && option.key ? String(option.key) : '',
        label: option && option.label ? String(option.label) : '',
    };
}

function normalizeColumn(column) {
    return {
        key: column && column.key ? String(column.key) : '',
        label: column && column.label ? String(column.label) : '',
        type: column && TABLE_COLUMN_TYPES.includes(column.type) ? column.type : 'text',
        required: Boolean(column && column.required),
    };
}

function normalizeCondition(condition) {
    if (! condition || typeof condition !== 'object' || ! condition.field_key) {
        return { field_key: '', operator: 'equals', value: '' };
    }

    return {
        field_key: String(condition.field_key),
        operator: String(condition.operator || 'equals'),
        value: String(condition.value || ''),
    };
}

function normalizeField(field) {
    return {
        field_key: field.field_key || '',
        label: field.label || '',
        type: field.type || 'text',
        section: field.section || '',
        help: field.help || '',
        placeholder: field.placeholder || '',
        required: Boolean(field.required),
        col_span: Number(field.col_span) || 12,
        show_in_table: Boolean(field.show_in_table),
        filterable: Boolean(field.filterable),
        preserve_case: Boolean(field.preserve_case),
        unique_in_matrix: Boolean(field.unique_in_matrix),
        default_value: field.default_value || '',
        min: field.min === null || field.min === undefined ? '' : field.min,
        max: field.max === null || field.max === undefined ? '' : field.max,
        max_length: field.max_length === null || field.max_length === undefined ? '' : field.max_length,
        allowed_extensions: field.allowed_extensions || '',
        lookup_role: field.lookup_role || '',
        lookup_attribute: field.lookup_attribute || '',
        show_when: normalizeCondition(field.show_when),
        table_columns: Array.isArray(field.table_columns) ? field.table_columns.map(normalizeColumn) : [],
        min_rows: field.min_rows === null || field.min_rows === undefined ? 0 : field.min_rows,
        max_rows: field.max_rows === null || field.max_rows === undefined ? 20 : field.max_rows,
        options: Array.isArray(field.options) ? field.options.map(normalizeOption) : [],
        _uid: nextKey(),
        _open: false,
        _touched: false,
    };
}

export default function matrixBuilder(config = {}) {
    return {
        fields: (config.fields || []).map(normalizeField),
        types: config.types || {},
        typeIcons: config.typeIcons || {},
        matrixName: config.matrixName || '',
        isPublished: Boolean(config.isPublished),
        maxTableFields: Number(config.maxTableFields) || 20,
        fichaAttributes: config.fichaAttributes || {},
        openAll: false,

        init() {
            if (this.fields.length === 0) {
                this.addField('text');
            }
        },

        get hasOptionFields() {
            return this.fields.some((field) => this.isOptionType(field.type));
        },

        /** Campos con nombre definido (el resto bloquea el guardado). */
        get namedFields() {
            return this.fields.filter((field) => String(field.label || '').trim() !== '').length;
        },

        get unnamedFields() {
            return this.fields.length - this.namedFields;
        },

        /** Columnas marcadas para el listado (tope configurable). */
        get tableColumnCount() {
            return this.fields.filter((field) => field.show_in_table).length;
        },

        get tableColumnsLeft() {
            return Math.max(0, this.maxTableFields - this.tableColumnCount);
        },

        /** Secciones ya usadas, para reutilizarlas sin volver a escribirlas. */
        get sections() {
            const names = this.fields
                .map((field) => String(field.section || '').trim())
                .filter((name) => name !== '');

            return [...new Set(names)];
        },

        /** Avance del borrador: nombre de la matriz + un punto por cada campo nombrado. */
        get completionPercent() {
            const total = this.fields.length + 1;
            const done = this.namedFields + (String(this.matrixName || '').trim() !== '' ? 1 : 0);

            return total === 0 ? 0 : Math.round((done * 100) / total);
        },

        /** Nombres repetidos: el backend los rechaza, aquí se avisan antes. */
        get duplicatedLabels() {
            const seen = new Map();
            const repeated = [];

            this.fields.forEach((field) => {
                const name = String(field.label || '').trim().toLowerCase().replace(/\s+/g, ' ');

                if (name === '') {
                    return;
                }

                seen.set(name, (seen.get(name) || 0) + 1);
            });

            seen.forEach((count, name) => {
                if (count > 1) {
                    repeated.push(name);
                }
            });

            return repeated;
        },

        isDuplicateLabel(field) {
            const name = String(field.label || '').trim().toLowerCase().replace(/\s+/g, ' ');

            return name !== '' && this.duplicatedLabels.includes(name);
        },

        /** Abre el campo desde el resumen y lo lleva a la vista. */
        focusField(index) {
            const field = this.fields[index];

            if (! field) {
                return;
            }

            field._open = true;

            const element = document.getElementById(`matrix-field-${index}`);

            if (element) {
                element.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        },

        get json() {
            return JSON.stringify(this.fields.map((field) => ({
                field_key: field.field_key,
                label: field.label,
                type: field.type,
                section: field.section,
                help: field.help,
                placeholder: field.placeholder,
                default_value: field.default_value,
                required: field.required,
                col_span: field.col_span,
                show_in_table: field.show_in_table,
                filterable: field.filterable,
                preserve_case: field.preserve_case,
                unique_in_matrix: field.unique_in_matrix,
                min: field.min,
                max: field.max,
                max_length: field.max_length,
                allowed_extensions: field.allowed_extensions,
                lookup_role: field.lookup_role,
                lookup_attribute: field.lookup_attribute,
                show_when: field.show_when.field_key === '' ? null : field.show_when,
                table_columns: field.table_columns
                    .filter((column) => String(column.label || '').trim() !== '')
                    .map((column) => ({
                        key: column.key,
                        label: column.label.trim(),
                        type: column.type,
                        required: column.required,
                    })),
                min_rows: field.min_rows,
                max_rows: field.max_rows,
                options: field.options
                    .filter((option) => String(option.label || '').trim() !== '')
                    .map((option) => ({
                        key: option.key,
                        label: option.label.trim(),
                    })),
            })));
        },

        isOptionType(type) {
            return OPTION_TYPES.includes(type);
        },

        isFullWidth(type) {
            return FULL_WIDTH_TYPES.includes(type);
        },

        isTableType(type) {
            return type === 'table';
        },

        supportsLookup(type) {
            return LOOKUP_TYPES.includes(type);
        },

        typeLabel(type) {
            return this.types[type] || type;
        },

        /** Nombres de campos que pueden usarse como condición (excluye el propio y la firma). */
        conditionCandidates(index) {
            const current = this.fields[index];

            return this.fields
                .filter((field, position) => position !== index && String(field.label || '').trim() !== '' && field.type !== 'file' && field.type !== 'signature' && field.type !== 'table')
                .map((field) => ({ key: field.field_key, label: field.label, type: field.type, options: field.options }));
        },

        /** Candidatos para la llave de consulta: solo un campo de texto puede serlo. */
        lookupKeyTaken(index) {
            return this.fields.some((field, position) => position !== index && field.lookup_role === 'key');
        },

        /** Renombra una sección en todos los campos que la usan. */
        renameSection(oldName, newName) {
            const target = String(oldName || '').trim();
            const replacement = String(newName || '').trim();

            if (target === '' || replacement === '' || target === replacement) {
                return;
            }

            this.fields.forEach((field) => {
                if (String(field.section || '').trim() === target) {
                    field.section = replacement;
                }
            });
        },

        addField(type = 'text') {
            this.fields.push(normalizeField({
                type,
                col_span: this.isFullWidth(type) ? 12 : 6,
                options: this.isOptionType(type) ? [{ key: '', label: '' }] : [],
                table_columns: type === 'table' ? [{ key: '', label: '', type: 'text', required: false }] : [],
                _open: true,
            }));

            this.fields[this.fields.length - 1]._open = true;
        },

        duplicateField(index) {
            const source = this.fields[index];

            if (! source) {
                return;
            }

            const copy = normalizeField({ ...source, field_key: '' });
            copy.label = `${source.label} (copia)`;
            // Una copia no puede repetir la llave de consulta de la Ficha.
            copy.lookup_role = '';
            copy.lookup_attribute = '';
            copy._open = true;

            this.fields.splice(index + 1, 0, copy);
        },

        removeField(index) {
            if (this.fields.length <= 1) {
                this.fields[index].label = '';
                this.fields[index]._open = true;

                return;
            }

            // Si otro campo dependía de este, se limpia la condición.
            const removed = this.fields[index];
            this.fields.forEach((field) => {
                if (field.show_when.field_key === removed.field_key) {
                    field.show_when = { field_key: '', operator: 'equals', value: '' };
                }
            });

            this.fields.splice(index, 1);
        },

        moveField(index, direction) {
            const target = index + direction;

            if (target < 0 || target >= this.fields.length) {
                return;
            }

            const [field] = this.fields.splice(index, 1);
            this.fields.splice(target, 0, field);
        },

        toggleField(index) {
            this.fields[index]._open = ! this.fields[index]._open;
        },

        collapseAll() {
            this.openAll = false;
            this.fields.forEach((field) => {
                field._open = false;
            });
        },

        expandAll() {
            this.openAll = true;
            this.fields.forEach((field) => {
                field._open = true;
            });
        },

        /** Al cambiar el tipo se limpian las reglas que ya no aplican. */
        changeType(index, type) {
            const field = this.fields[index];

            if (! field) {
                return;
            }

            field.type = type;

            if (this.isOptionType(type) && field.options.length === 0) {
                field.options.push({ key: '', label: '' });
            }

            if (this.isTableType(type) && field.table_columns.length === 0) {
                this.addTableColumn(index);
            }

            if (this.isFullWidth(type)) {
                field.col_span = 12;
            }

            if (type === 'file' || type === 'signature' || type === 'table') {
                field.placeholder = '';
                field.show_in_table = false;
                field.filterable = false;
            }

            if (! this.supportsLookup(type)) {
                field.lookup_role = '';
                field.lookup_attribute = '';
            }

            if (! ['text', 'number', 'date'].includes(type)) {
                field.unique_in_matrix = false;
            }
        },

        /** Marca/quita una columna del listado respetando el tope. */
        toggleTableColumn(field) {
            if (! field.show_in_table && this.tableColumnCount >= this.maxTableFields) {
                field.show_in_table = false;

                return;
            }

            field.show_in_table = ! field.show_in_table;
        },

        addTableColumn(index) {
            const field = this.fields[index];

            if (! field || field.table_columns.length >= 12) {
                return;
            }

            field.table_columns.push({ key: '', label: '', type: 'text', required: false });
        },

        removeTableColumn(index, columnIndex) {
            const field = this.fields[index];

            if (! field || field.table_columns.length <= 1) {
                return;
            }

            field.table_columns.splice(columnIndex, 1);
        },

        addOption(index) {
            this.fields[index]?.options.push({ key: '', label: '' });
        },

        removeOption(index, optionIndex) {
            const field = this.fields[index];

            if (! field || field.options.length <= 1) {
                return;
            }

            field.options.splice(optionIndex, 1);
        },

        moveOption(index, optionIndex, direction) {
            const field = this.fields[index];
            const target = optionIndex + direction;

            if (! field || target < 0 || target >= field.options.length) {
                return;
            }

            const [option] = field.options.splice(optionIndex, 1);
            field.options.splice(target, 0, option);
        },
    };
}
