<x-app-layout>
    <x-ui.page>
        <div class="space-y-6">
            <div class="rounded-lg bg-white p-4 shadow sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="rounded-lg bg-white p-4 shadow sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>
        </div>
    </x-ui.page>
</x-app-layout>
