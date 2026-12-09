@use('App\Support\Ui')
@php
    $sel = Ui::CONTROL.' appearance-none pr-8';
    $roleTone = ['ceo' => 'bg-emerald-50 text-emerald-700', 'chief_of_staff' => 'bg-blue-50 text-blue-700', 'assistant_chief_of_staff' => 'bg-sky-50 text-sky-700', 'admin' => 'bg-slate-100 text-slate-600', 'hod' => 'bg-purple-50 text-purple-700', 'regional_coordinator' => 'bg-amber-50 text-amber-700'];
    $item = 'flex w-full items-center gap-2.5 px-3 py-2 text-[13px] text-left text-slate-600 hover:bg-emerald-50 hover:text-emerald-700';
@endphp
<x-ui.page icon="fa-users-gear" title="User accounts" subtitle="One active account per role (the CEO may have more than one): CEO, Chief of Staff, Assistant Chief of Staff, System Administrator (settings and logs only), one Head of Department per department and one Regional Coordinator per region. Accounts are deactivated, never deleted.">
    <x-slot:actions>
        <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false">
            <button type="button" @click="open = !open" class="{{ Ui::BTN_PRIMARY }}" aria-haspopup="true" :aria-expanded="open"><i class="fa-solid fa-user-plus text-xs"></i>Add an account<i class="fa-solid fa-chevron-down text-[9px]"></i></button>
            <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 z-30 mt-2 w-72 rounded-xl border border-slate-200 bg-white shadow-lg py-1.5">
                @foreach (\App\Models\User::ROLES as $roleKey => $label)
                    @continue (in_array($roleKey, \App\Models\User::REGIONAL_ROLES, true))
                    <button type="button" wire:click="openCreate('{{ $roleKey }}')" @click="open = false" class="{{ $item }}"><i class="fa-solid fa-user-shield w-4 text-slate-400"></i><span class="flex-1">{{ $label }}</span>@if ($vacant->has($roleKey))<x-ui.badge classes="bg-red-50 text-red-700">Vacant</x-ui.badge>@endif</button>
                @endforeach
                @can('staff.directory')
                    <a href="{{ route('staff.index') }}" wire:navigate class="{{ $item }} border-t border-slate-100 mt-1.5 pt-2.5"><i class="fa-solid fa-map-location-dot w-4 text-slate-400"></i><span class="flex-1">Regional Coordinator<span class="block text-[11px] text-slate-400">appointed from the staff list</span></span></a>
                @endcan
            </div>
        </div>
    </x-slot:actions>

    <x-slot:stats>
        <x-ui.stat :index="0" icon="fa-user-check" label="Active accounts" :value="$counts['active']" tone="emerald" :sub="$counts['inactive'].' deactivated'" />
        <x-ui.stat :index="1" icon="fa-shield-halved" label="Two-factor not set up" :value="$counts['no2fa']" :tone="$counts['no2fa'] ? 'amber' : 'slate'" sub="active accounts" />
        <x-ui.stat :index="2" icon="fa-lock" label="Locked" :value="$counts['locked']" :tone="$counts['locked'] ? 'red' : 'slate'" sub="too many wrong passwords" />
        <x-ui.stat :index="3" icon="fa-right-to-bracket" label="Never signed in" :value="$counts['never']" :tone="$counts['never'] ? 'blue' : 'slate'" sub="active accounts" />
    </x-slot:stats>

    <x-slot:filters>
        <div class="relative flex items-center flex-1 min-w-[12rem]">
            <i class="fa-solid fa-magnifying-glass absolute left-3 text-gray-400 text-xs pointer-events-none"></i>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, email, mobile, department or region…" class="{{ Ui::CONTROL }} pl-9" aria-label="Search accounts">
        </div>
        <select wire:model.live="roleFilter" class="{{ $sel }} shrink-0 sm:w-52" aria-label="Role"><option value="">All roles</option>@foreach (\App\Models\User::ROLES as $roleKey => $label)<option value="{{ $roleKey }}">{{ $label }}</option>@endforeach</select>
        <select wire:model.live="departmentFilter" class="{{ $sel }} shrink-0 sm:w-52" aria-label="Department"><option value="">All departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
        <select wire:model.live="securityFilter" class="{{ $sel }} shrink-0 sm:w-48" aria-label="Security"><option value="">Any security state</option><option value="no_2fa">Two-factor not set up</option><option value="locked">Locked</option><option value="never">Never signed in</option><option value="no_mobile">No mobile number</option></select>
        <select wire:model.live="statusFilter" class="{{ $sel }} shrink-0 sm:w-40" aria-label="Status"><option value="active">Active</option><option value="inactive">Deactivated</option><option value="all">All</option></select>
        @if ($filtered)<button type="button" wire:click="clearFilters" class="{{ Ui::BTN_NEUTRAL }} !py-2"><i class="fa-solid fa-xmark text-xs"></i>Clear</button>@endif
    </x-slot:filters>

    @if ($oneTimePassword)
        <div class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm" role="alert">
            <p class="font-semibold"><i class="fa-solid fa-key mr-1"></i>One-time password for {{ $oneTimeFor }}</p>
            <p class="font-numeric text-base mt-1 select-all">{{ $oneTimePassword }}</p>
            <p class="text-[12px] mt-1">Shown once. Share it privately. Two-factor authentication must be set up at first sign-in.</p>
            <button type="button" wire:click="$set('oneTimePassword', null)" class="mt-2 {{ Ui::BTN_TINT }}">I have shared it</button>
        </div>
    @endif

    @if ($vacant->isNotEmpty() && ! $filtered)
        <div class="px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-[13px] flex flex-wrap items-center gap-x-3 gap-y-1.5">
            <span><i class="fa-solid fa-triangle-exclamation mr-1.5"></i>No active account for: <strong>{{ $vacant->implode(', ') }}</strong>.</span>
            @foreach ($vacant as $roleKey => $label)<button type="button" wire:click="openCreate('{{ $roleKey }}')" class="{{ Ui::BTN_TINT }}">Add {{ $label }}</button>@endforeach
        </div>
    @endif

    <x-ui.card title="Accounts" icon="fa-users-gear" :count="$accounts->count().($filtered ? ' shown' : '')">
        @if ($accounts->isEmpty())
            <x-ui.empty icon="fa-user-slash" title="No accounts match" line="Change the search or the filters." class="!py-10">
                @if ($filtered)<button type="button" wire:click="clearFilters" class="mt-3 {{ Ui::BTN_NEUTRAL }}">Clear the filters</button>@endif
            </x-ui.empty>
        @else
            <table class="w-full">
                <thead class="border-b border-slate-100"><tr>
                    <th class="{{ Ui::TH }}">Account</th><th class="{{ Ui::TH }}">Role</th><th class="{{ Ui::TH }} hidden md:table-cell">Security</th><th class="{{ Ui::TH }} hidden lg:table-cell">Last sign-in</th><th class="{{ Ui::TH }}"><span class="sr-only">Actions</span></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($accounts as $u)
                        @php $r = $u->roleName(); $initials = collect(explode(' ', $u->name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode(''); @endphp
                        <tr wire:key="acc-{{ $u->id }}" class="{{ $u->is_active ? '' : 'opacity-60' }} hover:bg-slate-50/60">
                            <td class="{{ Ui::TD }}">
                                <div class="flex items-start gap-3">
                                    <span class="w-9 h-9 rounded-full bg-emerald-50 text-emerald-700 text-[12px] font-bold flex items-center justify-center shrink-0">{{ $initials }}</span>
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-700">{{ $u->name }}@if ($u->is(auth()->user()))<span class="ml-1.5 text-[10px] font-semibold text-emerald-700">YOU</span>@endif</p>
                                        <p class="text-[12px] text-slate-400 truncate">{{ $u->email }}</p>
                                        @if ($u->staff && $u->staff->name !== $u->name)<p class="text-[12px] text-slate-500"><i class="fa-solid fa-id-badge mr-1 text-slate-300"></i>Officer: {{ $u->staff->name }}</p>@endif
                                        <p class="text-[12px] text-slate-400 font-numeric">{{ $u->mobileNumber() ?? 'No mobile number: no SMS' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="{{ Ui::TD }}">
                                <x-ui.badge :classes="$roleTone[$r] ?? 'bg-slate-100 text-slate-600'">{{ $r ? \App\Models\User::ROLES[$r] : 'No role' }}</x-ui.badge>
                                @if ($u->department || $u->region)<p class="text-[12px] text-slate-500 mt-1">{{ $r === \App\Models\User::ROLE_RC ? $u->region?->name.($u->department ? ' · '.$u->department->name : '') : $u->department?->name }}</p>
                                @elseif ($r === \App\Models\User::ROLE_HOD)<p class="text-[12px] text-red-600 mt-1">Not linked to a department</p>@endif
                            </td>
                            <td class="{{ Ui::TD }} hidden md:table-cell">
                                @if (! $u->is_active)<x-ui.badge>Deactivated</x-ui.badge>
                                @else
                                    <div class="flex flex-col items-start gap-1">
                                        <x-ui.badge :classes="$u->two_factor_confirmed_at ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'" icon="fa-shield-halved">{{ $u->two_factor_confirmed_at ? 'Two-factor on' : 'Two-factor not set up' }}</x-ui.badge>
                                        @if ($u->isLocked())<x-ui.badge classes="bg-red-50 text-red-700" icon="fa-lock">Locked until {{ $u->locked_until->format('H:i') }}</x-ui.badge>@endif
                                    </div>
                                @endif
                            </td>
                            <td class="{{ Ui::TD }} hidden lg:table-cell font-numeric whitespace-nowrap">{{ $u->last_login_at?->format('d M Y H:i') ?? 'never' }}</td>
                            <td class="{{ Ui::TD }}">
                                <div class="flex items-center justify-end gap-1.5">
                                    @if (! $u->is_active)
                                        <button type="button" wire:click="reactivate({{ $u->id }})" class="{{ Ui::BTN_TINT }}">Reactivate</button>
                                    @else
                                        @if ($u->isLocked())<button type="button" wire:click="unlock({{ $u->id }})" class="{{ Ui::BTN_TINT }}"><i class="fa-solid fa-lock-open text-[9px]"></i>Unlock</button>@endif
                                        <button type="button" wire:click="openContact({{ $u->id }})" class="{{ Ui::BTN_TINT }} hidden sm:inline-flex">Contact</button>
                                        <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false">
                                            <button type="button" @click="open = !open" class="{{ Ui::BTN_ICON }}" aria-label="More actions for {{ $u->name }}" aria-haspopup="true" :aria-expanded="open"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                            <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 z-20 mt-1 w-56 rounded-xl border border-slate-200 bg-white shadow-lg py-1.5">
                                                <button type="button" wire:click="openContact({{ $u->id }})" @click="open = false" class="{{ $item }}"><i class="fa-solid fa-address-card w-4 text-slate-400"></i>Contact details</button>
                                                @if ($r === \App\Models\User::ROLE_HOD)<button type="button" wire:click="openDepartment({{ $u->id }})" @click="open = false" class="{{ $item }}"><i class="fa-solid fa-building-user w-4 text-slate-400"></i>Change department</button>@endif
                                                <button type="button" wire:click="sendPasswordLink({{ $u->id }})" @click="open = false" class="{{ $item }}"><i class="fa-solid fa-envelope w-4 text-slate-400"></i>Email password link</button>
                                                <button type="button" wire:click="confirmReset({{ $u->id }})" @click="open = false" class="{{ $item }}"><i class="fa-solid fa-key w-4 text-slate-400"></i>Reset password</button>
                                                <button type="button" wire:click="resetTwoFactor({{ $u->id }})" @click="open = false" class="{{ $item }}"><i class="fa-solid fa-shield-halved w-4 text-slate-400"></i>Reset two-factor</button>
                                                @unless ($u->is(auth()->user()))
                                                    <button type="button" wire:click="deactivate({{ $u->id }})" @click="open = false" class="flex w-full items-center gap-2.5 px-3 py-2 text-[13px] text-left text-red-700 hover:bg-red-50 border-t border-slate-100 mt-1.5"><i class="fa-solid fa-user-slash w-4"></i>Deactivate</button>
                                                @endunless
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-ui.card>

    <x-ui.modal show="showDepartment" :open="$showDepartment" size="slim" icon="fa-building-user" title="Change department" subtitle="The Head of Department will see only the new department's memos.">
        <x-ui.field label="Department" for="d-dept" error="department_id" required>
            <select id="d-dept" wire:model="department_id" class="{{ Ui::CONTROL }} appearance-none pr-8"><option value="">Choose…</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
        </x-ui.field>
        <x-slot:footer>
            <button type="button" wire:click="$set('showDepartment', false)" class="{{ Ui::BTN_NEUTRAL }}">Cancel</button>
            <button type="button" wire:click="saveDepartment" wire:loading.attr="disabled" wire:target="saveDepartment" class="{{ Ui::BTN_PRIMARY }}"><i class="fa-solid fa-floppy-disk text-xs"></i>Save</button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal show="showContact" :open="$showContact" size="slim" icon="fa-address-card" title="Contact details" subtitle="Where the action-needed SMS go. The email is the sign-in address and does not change here.">
        <x-user.staff-pick :matches="$staffMatches" :picked="$pickedStaff" />
        <x-ui.field label="Mobile number" for="c-p" error="phone" hint="Leave empty to use the number on the staff list."><input id="c-p" type="tel" wire:model="phone" maxlength="30" class="{{ Ui::CONTROL }}" placeholder="e.g. 0712 345 678"></x-ui.field>
        <x-slot:footer>
            <button type="button" wire:click="$set('showContact', false)" class="{{ Ui::BTN_NEUTRAL }}">Cancel</button>
            <button type="button" wire:click="saveContact" wire:loading.attr="disabled" wire:target="saveContact" class="{{ Ui::BTN_PRIMARY }}"><i class="fa-solid fa-floppy-disk text-xs"></i>Save</button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal show="showReset" :open="$showReset" size="alert" icon="fa-key" title="Issue a new one-time password?" subtitle="The user is signed out and must sign in with the new password.">
        <x-slot:footer>
            <button type="button" wire:click="$set('showReset', false)" class="{{ Ui::BTN_NEUTRAL }}">Cancel</button>
            <button type="button" wire:click="resetPassword" wire:loading.attr="disabled" wire:target="resetPassword" class="{{ Ui::BTN_PRIMARY }}"><i class="fa-solid fa-key text-xs"></i>Reset password</button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal show="showCreate" :open="$showCreate" size="slim" icon="fa-user-plus" :title="'Create '.(\App\Models\User::ROLES[$role] ?? '').' account'" subtitle="A link to set their password is emailed to them; a one-time password is also shown once after saving.">
        @error('role')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
        @if (in_array($role, \App\Models\User::MULTI_SEAT_ROLES, true))
            <p class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-[12px] text-emerald-800"><i class="fa-solid fa-circle-info mr-1"></i>This account is added alongside any other active {{ \App\Models\User::ROLES[$role] }} account; nobody is replaced. Both can decide memos and receive the CEO's alerts.</p>
        @endif
        @if ($currentHolder)
            <label class="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 p-3 cursor-pointer">
                <input type="checkbox" wire:model="replaceHolder" class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                <span class="text-[12px] text-amber-900"><span class="font-semibold">Replace {{ $currentHolder->name }}</span> ({{ $currentHolder->email }}). Their account is deactivated and signed out, not deleted; memos, signatures and history stay. There can be only one active {{ \App\Models\User::ROLES[$role] }}{{ in_array($role, \App\Models\User::DEPARTMENTAL_ROLES, true) ? ' per department' : '' }}.</span>
            </label>
        @endif
        <x-user.staff-pick :matches="$staffMatches" :picked="$pickedStaff" />
        @if ($linkedAccount)
            <label class="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 p-3 cursor-pointer">
                <input type="checkbox" wire:model="takeOverStaff" class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                <span class="text-[12px] text-amber-900"><span class="font-semibold">Move the link</span> from the account of {{ $linkedAccount->name }} ({{ $linkedAccount->email }}{{ $linkedAccount->is_active ? '' : ', deactivated' }}) to this new account. That account stays active and keeps working; it keeps this officer's mobile number for its SMS. An officer can be linked to only one account.</span>
            </label>
        @endif
        <x-ui.field label="Full name" for="u-n" error="name" required><input id="u-n" type="text" wire:model="name" maxlength="255" class="{{ Ui::CONTROL }}"></x-ui.field>
        <x-ui.field label="Email" for="u-e" error="email" required hint="Their sign-in, and where action-needed emails go."><input id="u-e" type="email" wire:model="email" class="{{ Ui::CONTROL }}"></x-ui.field>
        <x-ui.field label="Mobile number" for="u-p" error="phone" hint="For the action-needed SMS. Leave empty to use the number on the staff list."><input id="u-p" type="tel" wire:model="phone" maxlength="30" class="{{ Ui::CONTROL }}" placeholder="e.g. 0712 345 678"></x-ui.field>
        @if (in_array($role, \App\Models\User::DEPARTMENTAL_ROLES, true))
            <x-ui.field label="Department" for="u-d" error="department_id" required hint="They will see and prepare only this department's memos.">
                <select id="u-d" wire:model="department_id" class="{{ Ui::CONTROL }} appearance-none pr-8"><option value="">Choose…</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
            </x-ui.field>
        @endif
        <x-slot:footer>
            <button type="button" wire:click="$set('showCreate', false)" class="{{ Ui::BTN_NEUTRAL }}">Cancel</button>
            <button type="button" wire:click="create" wire:loading.attr="disabled" wire:target="create" class="{{ Ui::BTN_PRIMARY }}"><i class="fa-solid fa-user-plus text-xs"></i>{{ $currentHolder && $replaceHolder ? 'Appoint and replace' : 'Create' }}</button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
