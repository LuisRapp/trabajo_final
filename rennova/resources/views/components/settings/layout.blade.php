<div class="flex items-start gap-6 max-md:flex-col">
    <div class="w-full pb-4 md:w-[220px]">
        <flux:navlist>
            <flux:navlist.item :href="route('profile.edit')" wire:navigate>{{ __('Perfil') }}</flux:navlist.item>
            <flux:navlist.item :href="route('password.edit')" wire:navigate>{{ __('Contraseña') }}</flux:navlist.item>
            @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
                <flux:navlist.item :href="route('two-factor.show')" wire:navigate>{{ __('Doble factor') }}</flux:navlist.item>
            @endif
            <flux:navlist.item :href="route('appearance.edit')" wire:navigate>{{ __('Apariencia') }}</flux:navlist.item>
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="min-w-0 flex-1 max-md:pt-6">
        <x-ui.card class="p-6">
            <h2 class="type-section-title">{{ $heading ?? '' }}</h2>

            @if (! empty($subheading))
                <p class="type-page-subtitle mt-1">{{ $subheading }}</p>
            @endif

            <div class="mt-5 w-full max-w-lg">
                {{ $slot }}
            </div>
        </x-ui.card>
    </div>
</div>
