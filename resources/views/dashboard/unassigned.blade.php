<x-layouts::app :title="__('Dashboard')">
    <x-ui.panel class="mx-auto mt-8 max-w-lg" :padded="false">
        <x-ui.empty-state icon="lock-closed" :heading="__('Your account has no role yet')" :description="__('An administrator needs to assign you a role before you can access the workspace.')" />
    </x-ui.panel>
</x-layouts::app>
