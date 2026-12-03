/**
 * Formulario de registro de una matriz.
 *
 * Cubre tres comportamientos que el Blade solo no puede dar:
 * - Consulta a la Ficha por cédula (lookup) para autollenar campos.
 * - Visibilidad condicional de un campo según otro (`show_when`).
 * - Filas repetibles del campo tabla.
 *
 * Los inputs siguen enviándose con `name="values[...]"`, así el POST es el
 * mismo de siempre; Alpine solo mantiene el espejo de valores.
 */
export default function matrixSubmissionForm(config = {}) {
    const initial = config.values || {};

    const normalizeValues = () => {
        const values = {};

        (config.fields || []).forEach((field) => {
            const key = field.field_key;
            const current = initial[key];
            const isMultiple = field.type === 'checkbox';

            // El campo tabla vive en `rows`, no en `values`.
            if (field.type === 'table') {
                return;
            }

            if (isMultiple) {
                values[key] = Array.isArray(current) ? current.map(String) : [];
            } else if (current === undefined || current === null) {
                values[key] = '';
            } else {
                values[key] = String(current);
            }
        });

        return values;
    };

    const normalizeRows = () => {
        const rows = {};

        (config.fields || []).forEach((field) => {
            if (field.type !== 'table') {
                return;
            }

            const current = initial[field.field_key];
            const columns = field.table_columns || [];
            const emptyRow = () => {
                const clean = {};
                columns.forEach((column) => {
                    clean[column.key] = '';
                });

                return clean;
            };

            if (Array.isArray(current) && current.length > 0) {
                rows[field.field_key] = current.map((row) => {
                    const clean = {};

                    columns.forEach((column) => {
                        clean[column.key] = row && row[column.key] !== undefined ? String(row[column.key]) : '';
                    });

                    return clean;
                });

                return;
            }

            const emptyRows = Math.max(1, Number(field.min_rows) || 0);
            rows[field.field_key] = Array.from({ length: emptyRows }, emptyRow);
        });

        return rows;
    };

    return {
        fields: config.fields || [],
        values: normalizeValues(),
        rows: {},
        conditions: config.conditions || {},
        lookupUrl: config.lookupUrl || '',
        lookupKey: config.lookupKey || '',
        lookupState: 'idle',
        lookupMessage: '',

        init() {
            this.rows = normalizeRows.call(this);
        },

        /** Cada campo de la Ficha que se puede rellenar. */
        lookupTargets: config.lookupTargets || {},

        get hasLookup() {
            return this.lookupUrl !== '' && this.lookupKey !== '';
        },

        /** Visibilidad según la condición del campo (una sola, sin combinaciones). */
        isVisible(fieldKey) {
            const condition = this.conditions[fieldKey];

            if (! condition || ! condition.field_key) {
                return true;
            }

            const raw = this.values[condition.field_key];
            const actual = Array.isArray(raw) ? raw.join(',') : String(raw === undefined || raw === null ? '' : raw).trim();
            const expected = String(condition.value || '');

            switch (condition.operator) {
                case 'equals':
                    return actual === expected;
                case 'not_equals':
                    return actual !== expected;
                case 'empty':
                    return actual === '';
                case 'not_empty':
                    return actual !== '';
                default:
                    return true;
            }
        },

        /** Consulta la Ficha al salir del campo llave y reparte los valores. */
        async lookup() {
            if (! this.hasLookup) {
                return;
            }

            const cedula = String(this.values[this.lookupKey] || '').trim();

            if (cedula === '') {
                this.lookupState = 'idle';
                this.lookupMessage = '';

                return;
            }

            this.lookupState = 'loading';
            this.lookupMessage = '';

            try {
                const url = new URL(this.lookupUrl, window.location.origin);
                url.searchParams.set('cedula', cedula);

                const response = await fetch(url.toString(), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (! response.ok) {
                    throw new Error('No se pudo consultar la Ficha.');
                }

                const payload = await response.json();

                if (! payload.found) {
                    this.lookupState = 'empty';
                    this.lookupMessage = payload.message || 'No se encontraron datos para esa cédula.';

                    return;
                }

                const attributes = payload.attributes || {};

                Object.entries(this.lookupTargets).forEach(([fieldKey, attribute]) => {
                    if (attributes[attribute] !== undefined) {
                        this.values[fieldKey] = String(attributes[attribute]);
                    }
                });

                this.lookupState = 'done';
                this.lookupMessage = payload.message || '';
            } catch (error) {
                this.lookupState = 'error';
                this.lookupMessage = 'No se pudo consultar la Ficha. Puedes escribir los datos manualmente.';
            }
        },

        addRow(fieldKey) {
            const field = this.fields.find((item) => item.field_key === fieldKey);
            const columns = field ? field.table_columns || [] : [];
            const maxRows = field ? Number(field.max_rows) || 20 : 20;

            if (! this.rows[fieldKey]) {
                this.rows[fieldKey] = [];
            }

            if (this.rows[fieldKey].length >= maxRows) {
                return;
            }

            const row = {};

            columns.forEach((column) => {
                row[column.key] = '';
            });

            this.rows[fieldKey].push(row);
        },

        removeRow(fieldKey, index) {
            if (! this.rows[fieldKey]) {
                return;
            }

            const field = this.fields.find((item) => item.field_key === fieldKey);
            const minRows = field ? Math.max(1, Number(field.min_rows) || 0) : 1;

            if (this.rows[fieldKey].length <= minRows) {
                return;
            }

            this.rows[fieldKey].splice(index, 1);
        },
    };
}
