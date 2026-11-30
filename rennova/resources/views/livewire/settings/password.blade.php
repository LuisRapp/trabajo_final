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
        <form autocomplete="off" method="POST" wire:submit="updatePassword" class="space-y-5"
            x-data="{ verActual: false, verNueva: false, verConfirmacion: false }">
            <div>
                <label for="password_actual" class="mb-1.5 block text-sm font-semibold text-tinta">Contraseña actual</label>
                <div class="relative">
                    <input id="password_actual" type="password" wire:model="current_password" required autocomplete="current-password"
                        x-bind:type="verActual ? 'text' : 'password'"
                        class="form-input pr-10 @error('current_password') border-tierra bg-tierra-suave @enderror">
                    <button type="button" x-on:click="verActual = !verActual"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-tinta-suave transition-colors hover:text-tinta"
                        x-bind:aria-label="verActual ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                        <flux:icon.eye class="size-4" x-show="!verActual" />
                        <flux:icon.eye-slash class="size-4" x-show="verActual" x-cloak />
                    </button>
                </div>
                @error('current_password') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_nueva" class="mb-1.5 block text-sm font-semibold text-tinta">Nueva contraseña</label>
                <div class="relative">
                    <input id="password_nueva" type="password" wire:model="password" required autocomplete="new-password"
                        x-bind:type="verNueva ? 'text' : 'password'"
                        class="form-input pr-10 @error('password') border-tierra bg-tierra-suave @enderror">
                    <button type="button" x-on:click="verNueva = !verNueva"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-tinta-suave transition-colors hover:text-tinta"
                        x-bind:aria-label="verNueva ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                        <flux:icon.eye class="size-4" x-show="!verNueva" />
                        <flux:icon.eye-slash class="size-4" x-show="verNueva" x-cloak />
                    </button>
                </div>
                @error('password') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_confirmacion" class="mb-1.5 block text-sm font-semibold text-tinta">Confirmar contraseña</label>
                <div class="relative">
                    <input id="password_confirmacion" type="password" wire:model="password_confirmation" required autocomplete="new-password"
                        x-bind:type="verConfirmacion ? 'text' : 'password'"
                        class="form-input pr-10 @error('password_confirmation') border-tierra bg-tierra-suave @enderror">
                    <button type="button" x-on:click="verConfirmacion = !verConfirmacion"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-tinta-suave transition-colors hover:text-tinta"
                        x-bind:aria-label="verConfirmacion ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                        <flux:icon.eye class="size-4" x-show="!verConfirmacion" />
                        <flux:icon.eye-slash class="size-4" x-show="verConfirmacion" x-cloak />
                    </button>
                </div>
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
