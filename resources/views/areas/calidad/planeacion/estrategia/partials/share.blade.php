@php
    $shareShowTrigger = $shareShowTrigger ?? true;
    $shareShowModal = $shareShowModal ?? true;
    $shareAssignees = $dofa->assignees->map(function ($row): array {
        return [
            'user_id' => (string) $row->user_id,
            'name' => (string) ($row->user?->name ?? 'Usuario #'.$row->user_id),
        ];
    })->values()->all();
@endphp

@if ($shareShowTrigger)
    {{-- Abre el modal de directores; no comparte hasta Guardar. --}}
    <button
        type="button"
        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
        title="Compartir DOFA"
        aria-label="Compartir DOFA"
        x-data=""
        x-on:click="$dispatch('open-modal', 'planeacion-dofa-share')"
    >
        <x-lucide-users width="18" height="18" aria-hidden="true" />
    </button>
@endif

@if ($shareShowModal)
    {{-- Compartir el DOFA institucional: los asignados diligencian su propio aporte. --}}
    <x-modal name="planeacion-dofa-share" maxWidth="3xl" focusable>
        <div
            class="modal-card ficha-empleados-masivos-modal planeacion-share-modal"
            x-data="planeacionDofaShareForm(@js([
                'assignees' => $shareAssignees,
                'users' => $shareUsers ?? [],
            ]))"
        >
            <div class="ficha-empleados-masivos-modal__header">
                <div class="ficha-empleados-masivos-modal__heading">
                    <span class="ficha-empleados-masivos-modal__heading-icon" aria-hidden="true">
                        <x-lucide-users width="18" height="18" aria-hidden="true" />
                    </span>
                    <div>
                        <h3 class="ficha-empleados-masivos-modal__title">Compartir DOFA</h3>
                        <p class="ficha-empleados-masivos-modal__lead">
                            Asigne a los directores que deben diligenciar este DOFA. Cada uno verá solo su aporte; Calidad ve el consolidado.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="ficha-empleados-masivos-modal__close"
                    aria-label="Cerrar"
                    x-on:click="$dispatch('close-modal', 'planeacion-dofa-share')"
                >
                    <x-lucide-x width="18" height="18" aria-hidden="true" />
                </button>
            </div>

            <div class="planeacion-share-modal__body">
                <div class="planeacion-share__add">
                    <div class="form-field planeacion-share__user">
                        <label class="form-label" for="dofa_share_user_id">Usuario activo</label>
                        <x-searchable-select
                            id="dofa_share_user_id"
                            name="dofa_share_user_id"
                            :options="$shareUsers ?? []"
                            value=""
                            placeholder="Seleccionar usuario"
                            search-placeholder="Buscar usuario…"
                            :allow-clear="true"
                        />
                    </div>
                    <button type="button" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary" title="Agregar usuario" aria-label="Agregar usuario" @click="addUser()">
                        <x-lucide-plus width="18" height="18" aria-hidden="true" />
                    </button>
                </div>
                <p class="planeacion-share__error" x-show="error" x-cloak x-text="error"></p>

                <form method="POST" action="{{ route('calidad.planeacion.estrategia.share', $dofa) }}" class="planeacion-share__form">
                    @csrf
                    <template x-for="(row, index) in assignees" :key="row.user_id">
                        <input type="hidden" :name="'assignees[' + index + '][user_id]'" :value="row.user_id">
                    </template>

                    <div class="data-table-wrap planeacion-share-modal__table">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Director</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-if="assignees.length === 0">
                                    <tr>
                                        <td colspan="2">Aún no hay directores asignados.</td>
                                    </tr>
                                </template>
                                <template x-for="(row, index) in assignees" :key="'row-' + row.user_id">
                                    <tr>
                                        <td x-text="row.name"></td>
                                        <td>
                                            <button type="button" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger" title="Quitar usuario" aria-label="Quitar usuario" @click="removeUser(index)">
                                                <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="ficha-empleados-masivos-modal__footer">
                        <button type="button" class="btn btn--secondary" x-on:click="$dispatch('close-modal', 'planeacion-dofa-share')">Cancelar</button>
                        <button type="submit" class="btn btn--primary">Guardar asignaciones</button>
                    </div>
                </form>
            </div>
        </div>
    </x-modal>

    @once
        <script>
            window.planeacionDofaShareForm = window.planeacionDofaShareForm || function (initial) {
                return {
                    assignees: initial.assignees || [],
                    users: initial.users || [],
                    error: '',
                    addUser() {
                        this.error = '';
                        const input = document.getElementById('dofa_share_user_id');
                        const userId = input ? String(input.value || '') : '';
                        if (! userId) {
                            this.error = 'Seleccione un usuario activo.';
                            return;
                        }
                        if (this.assignees.some((row) => String(row.user_id) === userId)) {
                            this.error = 'Ese usuario ya está asignado.';
                            return;
                        }
                        const option = this.users.find((row) => String(row.value) === userId);
                        this.assignees.push({
                            user_id: userId,
                            name: option ? option.label : userId,
                        });
                    },
                    removeUser(index) {
                        this.assignees.splice(index, 1);
                    },
                };
            };
        </script>
    @endonce
@endif
