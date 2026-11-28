<div class="flex items-start gap-6 max-md:flex-col">
    <nav class="flex w-full flex-col gap-0.5 pb-4 md:w-[220px]" aria-label="Configuración">
        <a href="{{ route('profile.edit') }}" wire:navigate
            class="sidebar-link {{ request()->routeIs('profile.edit') ? 'active' : '' }}">Perfil</a>

        <a href="{{ route('password.edit') }}" wire:navigate
            class="sidebar-link {{ request()->routeIs('password.edit') ? 'active' : '' }}">Contraseña</a>

        @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
            <a href="{{ route('two-factor.show') }}" wire:navigate
                class="sidebar-link {{ request()->routeIs('two-factor.*') ? 'active' : '' }}">Doble factor</a>
        @endif

        <a href="{{ route('appearance.edit') }}" wire:navigate
            class="sidebar-link {{ request()->routeIs('appearance.edit') ? 'active' : '' }}">Apariencia</a>
    </nav>

    <div class="h-px w-full bg-arena md:hidden"></div>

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
