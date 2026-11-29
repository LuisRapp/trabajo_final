<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->dispatch('password-updated');
    }
}; ?>

<section class="page-shell">
    @include('partials.settings-heading')

    <x-settings.layout :heading="__('Actualizar contraseña')" :subheading="__('Asegurate de usar una contraseña larga y aleatoria para mantener tu cuenta segura')">
        <form autocomplete="off" method="POST" wire:submit="updatePassword" class="space-y-5">
            <div>
                <label for="password_actual" class="mb-1.5 block text-sm font-semibold text-tinta">Contraseña actual</label>
                <input id="password_actual" type="password" wire:model="current_password" required autocomplete="current-password"
                    class="form-input @error('current_password') border-tierra bg-tierra-suave @enderror">
                @error('current_password') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_nueva" class="mb-1.5 block text-sm font-semibold text-tinta">Nueva contraseña</label>
                <input id="password_nueva" type="password" wire:model="password" required autocomplete="new-password"
                    class="form-input @error('password') border-tierra bg-tierra-suave @enderror">
                @error('password') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_confirmacion" class="mb-1.5 block text-sm font-semibold text-tinta">Confirmar contraseña</label>
                <input id="password_confirmacion" type="password" wire:model="password_confirmation" required autocomplete="new-password"
                    class="form-input @error('password_confirmation') border-tierra bg-tierra-suave @enderror">
                @error('password_confirmation') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center gap-3">
                <x-ui.button variant="primary" type="submit" data-test="update-password-button">
                    Guardar
                </x-ui.button>

                <x-action-message on="password-updated">
                    Guardado.
                </x-action-message>
            </div>
        </form>
    </x-settings.layout>
</section>
