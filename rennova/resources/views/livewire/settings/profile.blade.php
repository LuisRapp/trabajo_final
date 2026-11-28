<?php

use App\Models\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    public string $name = '';
    public string $email = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(Usuario::class)->ignore($user->id)
            ],
        ]);

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }
}; ?>

<section class="page-shell">
    @include('partials.settings-heading')

    <x-settings.layout :heading="__('Perfil')" :subheading="__('Actualizá tu nombre y correo electrónico')">
        <form autocomplete="off" wire:submit="updateProfileInformation" class="w-full space-y-5">
            <div>
                <label for="perfil_nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre</label>
                <input id="perfil_nombre" type="text" wire:model="name" required autofocus autocomplete="name"
                    class="form-input @error('name') border-tierra bg-tierra-suave @enderror">
                @error('name') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="perfil_email" class="mb-1.5 block text-sm font-semibold text-tinta">Correo electrónico</label>
                <input id="perfil_email" type="email" wire:model="email" required autocomplete="email"
                    class="form-input @error('email') border-tierra bg-tierra-suave @enderror">
                @error('email') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror

                @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! auth()->user()->hasVerifiedEmail())
                    <x-ui.alert variant="info" class="mt-3" :dismissible="false">
                        <div>
                            <p>Tu correo no está verificado.</p>

                            <button type="button" wire:click.prevent="resendVerificationNotification"
                                class="mt-1 text-sm font-semibold text-pino underline">
                                Hacé clic acá para reenviar el correo de verificación.
                            </button>

                            @if (session('status') === 'verification-link-sent')
                                <p class="mt-2 font-medium text-musgo">Se envió un nuevo enlace de verificación a tu correo.</p>
                            @endif
                        </div>
                    </x-ui.alert>
                @endif
            </div>

            <div class="flex items-center gap-3">
                <x-ui.button variant="primary" type="submit" data-test="update-profile-button">
                    Guardar
                </x-ui.button>

                <x-action-message on="profile-updated">
                    Guardado.
                </x-action-message>
            </div>
        </form>
    </x-settings.layout>

    <livewire:settings.delete-user-form />
</section>
