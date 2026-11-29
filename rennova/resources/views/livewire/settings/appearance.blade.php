<?php

use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    //
}; ?>

<section class="page-shell">
    @include('partials.settings-heading')

    <x-settings.layout :heading="__('Apariencia')" :subheading=" __('Actualizá la apariencia de tu cuenta')">
        <div x-data class="inline-flex overflow-hidden rounded-sm border border-arena" role="radiogroup" aria-label="Apariencia">
            @foreach ([['light', 'Claro'], ['dark', 'Oscuro'], ['system', 'Sistema']] as [$valor, $etiqueta])
                <label
                    class="cursor-pointer border-r border-arena px-4 py-2 text-sm font-semibold transition-colors last:border-r-0"
                    x-bind:class="$flux.appearance === '{{ $valor }}' ? 'bg-pino text-white' : 'bg-white text-tinta-suave hover:bg-corteza-suave'"
                >
                    <input type="radio" name="apariencia" value="{{ $valor }}" x-model="$flux.appearance" class="sr-only">
                    {{ $etiqueta }}
                </label>
            @endforeach
        </div>
    </x-settings.layout>
</section>
