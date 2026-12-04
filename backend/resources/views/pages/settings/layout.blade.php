<div class="crm-settings-layout">
    <div class="crm-settings-nav">
        <flux:navlist :aria-label="__('Settings')">
            <flux:navlist.item :href="route('profile.edit')" :current="request()->routeIs('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
            <flux:navlist.item :href="route('appearance.edit')" :current="request()->routeIs('appearance.edit')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
            <flux:navlist.item :href="route('security.edit')" :current="request()->routeIs('security.edit')" wire:navigate>{{ __('Security') }}</flux:navlist.item>
        </flux:navlist>
    </div>
    <section class="crm-section crm-settings-content">
        <div class="crm-section-heading">
            <div>
                <flux:heading level="2">{{ $heading ?? '' }}</flux:heading>
                <p class="crm-section-description">{{ $subheading ?? '' }}</p>
            </div>
        </div>
        <div class="mt-5 w-full min-w-0">{{ $slot }}</div>
    </section>
</div>
