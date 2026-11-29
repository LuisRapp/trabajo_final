<div class="page-shell">
    <x-ui.page-header title="Histórico de Roles Laborales" icon="clock" description="Jornal y precio por tonelada de cada rol, con su vigencia.">
        <x-slot:actions>
            @canany(['crear-historico-roles-laborales', 'editar-historico-roles-laborales'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo histórico
                </x-ui.button>
            @endcanany
        </x-slot:actions>
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-6">
            {{ session('message') }}
        </x-ui.alert>
    @endif

    <x-ui.card>
        <div class="p-4">
            <div class="mb-4 flex items-center gap-2 rounded-sm border border-arena bg-white px-3 py-2">
                <flux:icon.magnifying-glass class="size-4 shrink-0 text-tinta-suave" />
                <input autocomplete="off" type="text"
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none"
                    placeholder="Buscar por rol..."
                    wire:model.live.debounce.400ms="busqueda">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Rol</th>
                            <th class="text-right">Precio/Ton</th>
                            <th class="text-right">Jornal</th>
                            <th>Inicio</th>
                            <th>Fin</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($historicos as $historico)
                            <tr wire:key="row-{{ $historico->id }}">
                                <td><x-ui.badge variant="neutral">{{ $historico->id }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $historico->rolLaboral->nombre ?? 'N/A' }}</td>
                                <td class="text-right text-tinta-suave">${{ number_format($historico->precio_tonelada, 2, ',', '.') }}</td>
                                <td class="text-right text-tinta-suave">${{ number_format($historico->jornal_diario, 2, ',', '.') }}</td>
                                <td class="text-tinta-suave">{{ $historico->fecha_inicio ? \Carbon\Carbon::parse($historico->fecha_inicio)->format('d/m/Y') : '-' }}</td>
                                <td class="text-tinta-suave">{{ $historico->fecha_fin ? \Carbon\Carbon::parse($historico->fecha_fin)->format('d/m/Y') : 'Vigente' }}</td>
                                <td class="text-right">
                                    <div class="inline-flex justify-end gap-1">
                                        @can('editar-historico-roles-laborales')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square"
                                                wire:click="editar({{ $historico->id }})"
                                                title="Editar" />
                                        @endcan
                                        @can('eliminar-historico-roles-laborales')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$historico->id]"
                                                mensaje="¿Eliminar el histórico de «{{ $historico->rolLaboral->nombre ?? 'N/A' }}»?"
                                                detalle="El rol laboral no se elimina."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="7" message="No hay históricos registrados." icon="clock">
                                <x-slot:accion>
                                    @canany(['crear-historico-roles-laborales', 'editar-historico-roles-laborales'])
                                        <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                                            Crear el primero
                                        </x-ui.button>
                                    @endcanany
                                </x-slot:accion>
                            </x-empty-state>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $historicos->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-historico-roles-laborales', 'editar-historico-roles-laborales'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$historico_id ? 'Editar histórico' : 'Nuevo histórico'"
            :icon="$historico_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="rol_laboral_id" class="mb-1.5 block text-sm font-semibold text-tinta">Rol Laboral <span class="text-tierra">*</span></label>
                        <select id="rol_laboral_id" wire:model="rol_laboral_id"
                            class="form-input @error('rol_laboral_id') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($rolesLaborales as $rol)
                                <option value="{{ $rol->id_rol_laboral }}" wire:key="option-{{ $rol->id_rol_laboral }}">{{ $rol->nombre }}</option>
                            @endforeach
                        </select>
                        @error('rol_laboral_id') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="precio_tonelada" class="mb-1.5 block text-sm font-semibold text-tinta">Precio/Ton <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="number" id="precio_tonelada" wire:model="precio_tonelada" step="0.01"
                            class="form-input @error('precio_tonelada') border-tierra bg-tierra-suave @enderror"
                            placeholder="0.00">
                        @error('precio_tonelada') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="jornal_diario" class="mb-1.5 block text-sm font-semibold text-tinta">Jornal Diario <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="number" id="jornal_diario" wire:model="jornal_diario" step="0.01"
                            class="form-input @error('jornal_diario') border-tierra bg-tierra-suave @enderror"
                            placeholder="0.00">
                        @error('jornal_diario') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_inicio" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Inicio <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_inicio" wire:model="fecha_inicio"
                            class="form-input @error('fecha_inicio') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_inicio') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_fin" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Fin</label>
                        <input autocomplete="off" type="date" id="fecha_fin" wire:model="fecha_fin"
                            class="form-input @error('fecha_fin') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_fin') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="motivo_cambio" class="mb-1.5 block text-sm font-semibold text-tinta">Motivo del Cambio</label>
                        <input autocomplete="off" type="text" id="motivo_cambio" wire:model="motivo_cambio"
                            class="form-input @error('motivo_cambio') border-tierra bg-tierra-suave @enderror"
                            placeholder="Motivo">
                        @error('motivo_cambio') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $historico_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
