@php
    $selectedPermissions = collect($selectedPermissions ?? [])->all();
@endphp

<div class="space-y-5">
    @foreach($permissionGroups as $groupName => $group)
        @php $reserved = $groupName === 'Funciones reservadas'; @endphp
        <section class="overflow-hidden rounded-2xl border {{ $reserved ? 'border-amber-200 bg-amber-50/40' : 'border-slate-200 bg-slate-50/60' }}">
            <div class="border-b {{ $reserved ? 'border-amber-200' : 'border-slate-200' }} px-4 py-3 sm:px-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-800">{{ $groupName }}</h3>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $group['description'] }}</p>
                    </div>
                    @if($reserved)
                        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-amber-800">No visible en el menú</span>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 sm:p-5">
                @foreach($group['permissions'] as $permissionName => $permission)
                    <label class="group flex cursor-pointer items-start gap-3 rounded-xl border bg-white p-3.5 transition hover:border-sky-300 hover:shadow-sm {{ in_array($permissionName, $selectedPermissions, true) ? 'border-sky-300 ring-2 ring-sky-100' : 'border-slate-200' }}">
                        <input
                            type="checkbox"
                            name="permisos[]"
                            value="{{ $permissionName }}"
                            @checked(in_array($permissionName, $selectedPermissions, true))
                            class="mt-0.5 h-5 w-5 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                        >
                        <span class="min-w-0">
                            <span class="block text-sm font-bold leading-5 text-slate-800">{{ $permission['label'] }}</span>
                            <span class="mt-1 block text-xs leading-5 text-slate-500">{{ $permission['description'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </section>
    @endforeach
</div>

@error('permisos')
    <p class="mt-3 text-sm font-medium text-rose-600">{{ $message }}</p>
@enderror
@error('permisos.*')
    <p class="mt-3 text-sm font-medium text-rose-600">{{ $message }}</p>
@enderror
