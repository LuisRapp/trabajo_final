<div>
    @if($mostrarModal)
        <x-ui.modal
            title="Completar Orden de Mantenimiento"
            icon="check"
            size="lg"
            wire:key="modal-completar-{{ $orden_completar_id }}"
        >
            <x-slot:actions>
                <button type="button" class="text-white/80 transition-colors hover:text-white" wire:click="cerrarModal" aria-label="Cerrar">
                    <flux:icon.x-mark class="size-5" />
                </button>
            </x-slot:actions>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" icon="x-mark" wire:click="cerrarModal">
                    Cancelar
                </x-ui.button>
                <x-ui.button type="button" icon="check" wire:click="completarOrden" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="completarOrden">
                        Completar Orden
                    </span>
                    <span wire:loading wire:target="completarOrden">
                        <flux:icon.arrow-path class="size-4 inline animate-spin mr-1" />
                        Procesando...
                    </span>
                </x-ui.button>
            </x-slot:footer>
                    @error('general')
                        <x-ui.alert variant="danger" class="mb-4" :dismissible="false">
                            {{ $message }}
                        </x-ui.alert>
                    @enderror

                    <x-ui.alert variant="info" class="mb-6 text-sm" :dismissible="false">
                        <strong>Orden #{{ $orden_completar_info['id'] ?? 'N/A' }}</strong><br>
                        <strong>Maquinaria:</strong> {{ $orden_completar_info['maquinaria'] ?? 'N/A' }}<br>
                        <strong>Tipo:</strong> {{ $orden_completar_info['tipo'] ?? 'N/A' }}<br>
                        <strong>Fecha Inicio:</strong> {{ isset($orden_completar_info['fecha_inicio']) ? \Carbon\Carbon::parse($orden_completar_info['fecha_inicio'])->format('d/m/Y') : 'N/A' }}
                    </x-ui.alert>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <div>
                            <label class="block text-sm font-semibold text-tinta mb-2">Fecha Finalizacion <span class="text-tierra">*</span></label>
                            <input autocomplete="off" type="date" wire:model="fecha_fin_completar" class="form-input @error('fecha_fin_completar') ring-2 ring-tierra @enderror">
                            @error('fecha_fin_completar') <p class="mt-1 text-sm text-tierra">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-tinta mb-2">Mano de obra / costo adicional (opcional)</label>
                            <div class="flex items-center gap-2">
                                <span class="px-4 py-3 bg-corteza-suave text-tinta-suave rounded-sm border border-arena">$</span>
                                <input autocomplete="off" type="number" wire:model="costo_total_completar" step="1" min="0" class="flex-1 form-input @error('costo_total_completar') ring-2 ring-tierra @enderror" placeholder="0.00">
                            </div>
                            @error('costo_total_completar') <p class="mt-1 text-sm text-tierra">{{ $message }}</p> @enderror
                            <small class="text-tinta-suave text-xs mt-1 block">Costo adicional (ej: mano de obra). El costo de los insumos se calcula automaticamente al momento del cierre.</small>
                        </div>
                    </div>

                    <hr class="my-6 border-arena">
                    <h6 class="type-card-title mb-4 flex items-center gap-2">
                        <flux:icon.archive-box class="size-4" />
                        Insumos Utilizados
                        @if(!$orden_es_correctivo)
                            <x-ui.badge variant="info">Kit Preventivo</x-ui.badge>
                        @endif
                    </h6>

                    @foreach($insumos_usados as $index => $insumo)
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-4 p-4 bg-hueso rounded-sm border border-arena" wire:key="insumo-{{ $index }}">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-tinta mb-2">Insumo</label>
                                <select wire:model.live="insumos_usados.{{ $index }}.id_insumo" class="form-input" @disabled(! empty($insumo['es_critico']))>
                                    <option value="">Seleccione...</option>
                                    @foreach($insumosDisponibles as $ins)
                                        <option value="{{ $ins['id_insumo'] }}" wire:key="option-{{ $ins['id_insumo'] }}">
                                            {{ $ins['nombre'] }} (Stock: {{ number_format($ins['stock'], 2) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-tinta mb-2">Cantidad a usar</label>
                                <input autocomplete="off" type="number" wire:model="insumos_usados.{{ $index }}.cantidad" step="0.1" min="0" class="form-input" placeholder="0">
                                @if(!empty($insumo['id_insumo']))
                                    @php
                                        $stockDisponible = data_get($insumosDisponibles->firstWhere('id_insumo', $insumo['id_insumo']), 'stock', 0);
                                    @endphp
                                    <small class="text-tinta-suave text-xs mt-1 block">Disponible: {{ number_format($stockDisponible, 2) }}</small>
                                @endif
                            </div>
                            <div class="flex items-end justify-end">
                                @if(! empty($insumo['es_critico']))
                                    <x-ui.badge variant="warning">Obligatorio</x-ui.badge>
                                @elseif($index > 0 || count($insumos_usados) > 1)
                                    <x-ui.button type="button" size="sm" variant="danger" icon="trash" wire:click="eliminarInsumo({{ $index }})" title="Eliminar" />
                                @endif
                            </div>
                        </div>
                    @endforeach

                    <x-ui.button type="button" variant="secondary" icon="plus" wire:click="agregarInsumo" class="mt-4">
                        Agregar Insumo
                    </x-ui.button>
        </x-ui.modal>
    @endif
</div>
