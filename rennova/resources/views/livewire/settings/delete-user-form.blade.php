<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<section class="mt-6">
    <x-ui.card class="overflow-hidden">
        <x-ui.card-header
            title="Eliminar cuenta"
            description="Eliminá tu cuenta y todos sus datos de forma permanente."
            tone="danger"
        />

        <div class="p-6">
            <flux:modal.trigger name="confirm-user-deletion">
                <x-ui.button variant="danger" x-data="" x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')" data-test="delete-user-button">
                    Eliminar cuenta
                </x-ui.button>
            </flux:modal.trigger>
        </div>
    </x-ui.card>

    <flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
        <form autocomplete="off" method="POST" wire:submit="deleteUser" class="space-y-5">
            <div>
                <h2 class="type-section-title">¿Estás seguro de que querés eliminar tu cuenta?</h2>
                <p class="type-support mt-1">
                    Una vez eliminada tu cuenta, todos sus datos se borrarán de forma permanente. Ingresá tu contraseña para confirmar.
                </p>
            </div>

            <div>
                <label for="eliminar_password" class="mb-1.5 block text-sm font-semibold text-tinta">Contraseña</label>
                <input id="eliminar_password" type="password" wire:model="password"
                    class="form-input @error('password') border-tierra bg-tierra-suave @enderror">
                @error('password') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <x-ui.button variant="secondary" type="button">Cancelar</x-ui.button>
                </flux:modal.close>

                <x-ui.button variant="danger" type="submit" data-test="confirm-delete-user-button">
                    Eliminar cuenta
                </x-ui.button>
            </div>
        </form>
    </flux:modal>
</section>
