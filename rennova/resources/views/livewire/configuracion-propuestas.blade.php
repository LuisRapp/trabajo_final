<div class="page-shell">
    <x-ui.page-header
        title="Parámetros de propuestas"
        description="Cómo se arma la cuadrilla, en cuántos días se quiere terminar y quién recibe la orden de compra."
        icon="sparkles"
    />

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-4">{{ session('message') }}</x-ui.alert>
    @endif

    @if (session()->has('error'))
        <x-ui.alert variant="danger" class="mb-4" :dismissible="false">{{ session('error') }}</x-ui.alert>
    @endif

    <form autocomplete="off" wire:submit.prevent="guardar" class="space-y-4">
        <x-ui.card class="p-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="objetivo_dias" class="mb-1.5 block text-sm font-semibold text-tinta">Días objetivo</label>
                    <input autocomplete="off" type="number" id="objetivo_dias" wire:model="objetivo_dias" step="1" min="1"
                        class="form-input @error('objetivo_dias') border-tierra bg-tierra-suave @enderror">
                    <p class="mt-1 text-xs text-tinta-suave">En cuántos días querés terminar una tarea. Define cuántas cuadrillas se proponen.</p>
                    @error('objetivo_dias') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="hora_regeneracion" class="mb-1.5 block text-sm font-semibold text-tinta">Hora de regeneración</label>
                    <input autocomplete="off" type="time" id="hora_regeneracion" wire:model="hora_regeneracion"
                        class="form-input @error('hora_regeneracion') border-tierra bg-tierra-suave @enderror">
                    <p class="mt-1 text-xs text-tinta-suave">Cada noche, a esta hora, se recalculan las propuestas de los lotes activos.</p>
                    @error('hora_regeneracion') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
            </div>

            <p class="mt-4 border-t border-arena pt-3 text-xs text-tinta-suave">
                El sistema arma cuadrillas completas (una de cada capacidad) y suma más si el lote no entra
                en el objetivo. Si no alcanza con lo disponible, usa todo y lo informa.
            </p>
        </x-ui.card>

        @foreach ($this->tiposTarea as $tipo => $label)
            @php $plantilla = $plantillas[$tipo] ?? ['dias_por_ha' => 5, 'lineas' => []]; @endphp
            <x-ui.card class="p-5" wire:key="plantilla-{{ $tipo }}">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="type-card-title">{{ $label }}</h2>
                        <p class="mt-0.5 text-xs text-tinta-suave">
                            Una cuadrilla lleva una unidad de cada capacidad. Con más cuadrillas se repite la composición.
                        </p>
                    </div>
                    <div class="w-44">
                        <label for="dias-{{ $tipo }}" class="mb-1.5 block text-sm font-semibold text-tinta">Días por ha</label>
                        <input autocomplete="off" type="number" id="dias-{{ $tipo }}" step="0.1" min="0.01"
                            wire:model="plantillas.{{ $tipo }}.dias_por_ha"
                            class="form-input @error('plantillas.'.$tipo.'.dias_por_ha') border-tierra bg-tierra-suave @enderror">
                        @error('plantillas.'.$tipo.'.dias_por_ha') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="overflow-hidden rounded-sm border border-arena">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Capacidad</th>
                                <th class="w-24">Cantidad</th>
                                <th class="w-44">Se cubre con</th>
                                <th class="w-48">Si no hay máquina</th>
                                <th class="w-16 text-right"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse (($plantilla['lineas'] ?? []) as $i => $linea)
                                <tr wire:key="linea-{{ $tipo }}-{{ $i }}">
                                    <td>
                                        <select class="form-input"
                                            wire:model="plantillas.{{ $tipo }}.lineas.{{ $i }}.capacidad">
                                            @foreach (\App\Enums\CapacidadCuadrilla::valuesCuadrilla() as $valor)
                                                <option value="{{ $valor }}">{{ \App\Enums\CapacidadCuadrilla::etiqueta($valor) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input autocomplete="off" type="number" min="1" step="1" class="form-input"
                                            wire:model="plantillas.{{ $tipo }}.lineas.{{ $i }}.cantidad">
                                    </td>
                                    <td>
                                        <select class="form-input"
                                            wire:model="plantillas.{{ $tipo }}.lineas.{{ $i }}.provision">
                                            <option value="maquina">Máquina + operario</option>
                                            <option value="persona">Persona</option>
                                        </select>
                                    </td>
                                    <td>
                                        <select class="form-input"
                                            wire:model="plantillas.{{ $tipo }}.lineas.{{ $i }}.respaldo.capacidad">
                                            <option value="">Sin respaldo</option>
                                            @foreach (\App\Enums\CapacidadCuadrilla::cases() as $opcion)
                                                @continue($opcion->admiteMaquina())
                                                <option value="{{ $opcion->value }}">{{ $opcion->label() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="text-right">
                                        <x-ui.button size="sm" variant="ghost" icon="trash"
                                            wire:click="quitarLinea('{{ $tipo }}', {{ $i }})" title="Quitar línea" />
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-6 text-center text-sm text-tinta-suave">
                                        Sin líneas: esta tarea no propone recursos.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-3">
                    <x-ui.button size="sm" variant="secondary" icon="plus" wire:click="agregarLinea('{{ $tipo }}')">
                        Agregar línea
                    </x-ui.button>
                </div>

                @error('plantillas.'.$tipo.'.lineas') <p class="mt-2 text-xs text-tierra">{{ $message }}</p> @enderror
            </x-ui.card>
        @endforeach

        <x-ui.card class="p-5">
            <div class="mb-4">
                <h2 class="type-card-title">Destinatarios de la orden de compra</h2>
                <p class="mt-0.5 text-xs text-tinta-suave">
                    Usuarios que reciben el email con los insumos tildados y sus cantidades para la
                    primera semana. Si no marcás ninguno, se usa la lista
                    <code>PURCHASE_ORDER_EMAILS</code> del servidor y, si tampoco está, el
                    administrador configurado ahí.
                </p>
            </div>

            @if ($usuarios->isEmpty())
                <p class="text-sm text-tinta-suave">No hay usuarios cargados.</p>
            @else
                <div class="divide-y divide-arena rounded-sm border border-arena">
                    @foreach ($usuarios as $usuario)
                        <label class="flex cursor-pointer items-center gap-3 px-4 py-2.5 hover:bg-corteza-suave/60"
                            wire:key="destinatario-{{ $usuario->id }}">
                            <input autocomplete="off" type="checkbox"
                                class="rounded border-arena text-pino focus:ring-pino/20"
                                wire:model="destinatarios" value="{{ (string) $usuario->id }}">
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium text-tinta">{{ $usuario->name }}</span>
                                <span class="block truncate text-xs text-tinta-suave">{{ $usuario->email }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif

            @error('destinatarios.*') <p class="mt-2 text-xs text-tierra">{{ $message }}</p> @enderror
        </x-ui.card>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <x-ui.confirmador
                accion="restaurar"
                mensaje="¿Restaurar los parámetros de propuestas por defecto?"
                detalle="Se descartan las plantillas editadas."
                titulo="Restaurar parámetros"
                etiqueta="Restaurar"
                texto="Restaurar valores por defecto"
                variante="secondary"
                icono="arrow-uturn-left"
                tituloBoton="Restaurar valores por defecto"
            />
            <x-ui.button type="submit" icon="check">Guardar parámetros</x-ui.button>
        </div>
    </form>
</div>
