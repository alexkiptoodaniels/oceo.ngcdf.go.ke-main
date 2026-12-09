<?php

namespace App\Livewire;

use App\Livewire\Concerns\RunsActions;
use App\Models\Department;
use App\Models\Staff;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\StaffVisibility;
use App\Support\MobileNumber;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * FRD CF-01 / CF-04: one active holder per role in User::ROLES (one per
 * department for Heads of Department), managed by the Chief of Staff or the
 * System Administrator. Accounts are deactivated, never deleted.
 *
 * An account is made from an officer on the staff list where possible: it
 * picks up their name, email, mobile number and department, and keeps the
 * link, so the action-needed SMS reach them (App\Services\OutboundAlerts).
 */
#[Layout('layouts.admin')]
#[Title('User accounts')]
class Users extends Component
{
    use RunsActions;

    // Search and filters (7 Dec 2026)
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $roleFilter = '';

    #[Url(except: 'active')]
    public string $statusFilter = 'active';

    #[Url(except: '')]
    public string $securityFilter = '';

    #[Url(except: '')]
    public string $departmentFilter = '';

    /** The officer is already linked to another account (for example the default CEO account): move the link to the new one. */
    public bool $takeOverStaff = false;

    /** Appointing a new holder of a single-seat role: end the current holder's account in the same step. */
    public bool $replaceHolder = false;

    public bool $showCreate = false;

    public string $role = '';

    public string $name = '';

    public string $email = '';

    public string $department_id = '';

    public string $phone = '';

    /** The officer on the staff list the account is made from or linked to. */
    public ?int $staff_id = null;

    public string $staffSearch = '';

    public bool $showContact = false;

    public ?int $contactUserId = null;

    public bool $showDepartment = false;

    public ?int $departmentUserId = null;

    /** Shown once after creating or resetting, never stored in plain text. */
    public ?string $oneTimePassword = null;

    public ?string $oneTimeFor = null;

    public bool $showReset = false;

    public ?int $resetId = null;

    private function guard(): void
    {
        abort_unless(Auth::user()->can('users.manage'), 403);
    }

    public function openCreate(string $role): void
    {
        // A Regional Coordinator is appointed from the staff list (their duty station gives the region).
        abort_unless(array_key_exists($role, User::ROLES) && ! in_array($role, User::REGIONAL_ROLES, true), 404);
        $this->role = $role;
        $this->reset(['name', 'email', 'department_id', 'phone', 'staff_id', 'staffSearch', 'contactUserId', 'replaceHolder', 'takeOverStaff']);
        $this->resetErrorBag();
        $this->showCreate = true;
    }

    /**
     * Picks an officer from the staff list. Creating an account, it fills in their name, email, mobile and
     * (for a Head of Department) department; on the contact popup, it links them and takes their mobile.
     */
    public function pickStaff(int $id): void
    {
        $staff = Staff::query()->active()->findOrFail($id);
        $this->staff_id = $staff->id;
        $this->staffSearch = '';
        $this->phone = (string) $staff->phone ?: $this->phone;

        if (! $this->contactUserId) {
            $this->name = $staff->name;
            $this->email = (string) $staff->email ?: $this->email;
            if ($this->isDepartmental($this->role) && $staff->department_id) {
                $this->department_id = (string) $staff->department_id;
            }
        }
    }

    public function clearStaff(): void
    {
        $this->staff_id = null;
    }

    public function openContact(int $id): void
    {
        $user = User::query()->findOrFail($id);
        $this->contactUserId = $id;
        $this->phone = (string) $user->phone;
        $this->staff_id = $user->staff_id;
        $this->staffSearch = '';
        $this->resetErrorBag();
        $this->showContact = true;
    }

    /** The mobile number for the action-needed SMS, and the officer the account belongs to. */
    public function saveContact(): void
    {
        $this->guard();
        $user = User::query()->findOrFail($this->contactUserId);
        $this->validate($this->contactRules($user->id), [], ['staff_id' => 'officer', 'phone' => 'mobile number']);

        $user->update(['phone' => MobileNumber::normalise($this->phone), 'staff_id' => $this->staff_id]);
        $this->reset(['showContact', 'contactUserId', 'phone', 'staff_id', 'staffSearch']);
        $this->toast("{$user->name}'s contact details saved.");
    }

    /** @return array<string, list<mixed>> */
    private function contactRules(?int $ignoreUserId = null): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:30', fn (string $attribute, mixed $value, Closure $fail) => MobileNumber::isValid($value) || $fail('Enter a Kenyan mobile number, e.g. 0712 345 678.')],
            'staff_id' => ['nullable', 'exists:staff,id', Rule::unique('users', 'staff_id')->ignore($ignoreUserId)],
        ];
    }

    public function create(): void
    {
        $this->guard();
        $linked = $this->staff_id ? User::query()->where('staff_id', $this->staff_id)->first() : null;
        $moveLink = $linked && $this->takeOverStaff;

        $this->validate([
            'role' => ['required', 'in:'.implode(',', array_keys(collect(User::ROLES)->except(User::REGIONAL_ROLES)->all()))],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'department_id' => [$this->isDepartmental($this->role) ? 'required' : 'nullable', 'exists:departments,id'],
            ...($moveLink ? ['phone' => $this->contactRules()['phone'], 'staff_id' => ['nullable', 'exists:staff,id']] : $this->contactRules()),
        ], ['staff_id.unique' => $linked ? "This officer is already linked to the account of {$linked->name} ({$linked->email}). Tick \"Move the link\" below to link them to this new account instead." : 'This officer already has an account.'], ['department_id' => 'department', 'staff_id' => 'officer', 'phone' => 'mobile number']);

        $holder = $this->activeHolder($this->role, $this->isDepartmental($this->role) ? (int) $this->department_id : null);
        if ($holder && ! $this->replaceHolder) {
            $this->addError('role', $this->isDepartmental($this->role)
                ? "{$holder->name} is already the active Head of Department for this department. Tick \"Replace\" to appoint this person instead, or deactivate that account first."
                : "{$holder->name} is the active ".User::ROLES[$this->role].'. Tick "Replace" to appoint this person instead, or deactivate that account first.');

            return;
        }
        if ($holder?->is(Auth::user())) {
            $this->addError('role', 'You cannot replace your own account. Ask another administrator to appoint the new holder.');

            return;
        }

        $password = Str::password(16);
        $user = DB::transaction(function () use ($password, $holder, $linked, $moveLink) {
            // The officer's link moves to the new account; the old account keeps their mobile number so its SMS still reach them.
            if ($moveLink) {
                $linked->forceFill(['phone' => $linked->phone ?: $linked->mobileNumber(), 'staff_id' => null])->save();
                app(AuditLogger::class)->record($linked, 'staff_link_moved');
            }

            // The previous holder's account ends first (never deleted): signed out, history and signatures kept.
            if ($holder) {
                $holder->update(['is_active' => false]);
                DB::table(config('session.table', 'sessions'))->where('user_id', $holder->id)->delete();
                app(AuditLogger::class)->record($holder, 'replaced_as_'.$this->role);
            }

            $user = User::create([
                'name' => $this->name,
                'email' => strtolower(trim($this->email)),
                'phone' => MobileNumber::normalise($this->phone),
                'staff_id' => $this->staff_id,
                'department_id' => $this->isDepartmental($this->role) ? (int) $this->department_id : null,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole($this->role);

            return $user;
        });
        $this->mailPasswordLink($user, User::ROLES[$this->role]);

        $this->oneTimePassword = $password;
        $this->oneTimeFor = strtolower(trim($this->email));
        $this->showCreate = false;
        $this->replaceHolder = false;
        $this->takeOverStaff = false;
        if ($holder) {
            $this->toast("{$user->name} appointed as ".User::ROLES[$this->role].". {$holder->name}'s account is deactivated.");
        }
    }

    public function deactivate(int $id): void
    {
        $this->guard();
        $user = User::query()->findOrFail($id);

        if ($user->is(Auth::user())) {
            $this->toast('You cannot deactivate your own account.', 'error');

            return;
        }

        $user->update(['is_active' => false]);
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        $this->toast("{$user->name} deactivated and signed out.");
    }

    public function reactivate(int $id): void
    {
        $this->guard();
        $user = User::query()->findOrFail($id);

        if ($this->activeHolder($user->roleName(), $this->isDepartmental($user->roleName()) ? $user->department_id : null, $id, $user->region_id)) {
            $this->toast(match (true) {
                $this->isDepartmental($user->roleName()) => 'Another active account is already Head of this department.',
                $this->isRegional($user->roleName()) => 'Another active account is already Regional Coordinator of this region.',
                default => 'Another active account already holds this role.',
            }, 'error');

            return;
        }

        $user->update(['is_active' => true]);
        $this->toast("{$user->name} reactivated.");
    }

    public function openDepartment(int $id): void
    {
        $user = User::query()->findOrFail($id);
        $this->departmentUserId = $id;
        $this->department_id = (string) $user->department_id;
        $this->resetErrorBag();
        $this->showDepartment = true;
    }

    /** Move a Head of Department to another department; they then see only that department's memos. */
    public function saveDepartment(): void
    {
        $this->guard();
        $this->validate(['department_id' => ['required', 'exists:departments,id']], [], ['department_id' => 'department']);
        $user = User::query()->role(User::ROLE_HOD)->findOrFail($this->departmentUserId);

        if ($user->is_active && ($holder = $this->activeHolder(User::ROLE_HOD, (int) $this->department_id, $user->id))) {
            $this->addError('department_id', "{$holder->name} is already the active Head of that department.");

            return;
        }

        $user->update(['department_id' => (int) $this->department_id]);
        $this->reset(['showDepartment', 'departmentUserId', 'department_id']);
        $this->toast("{$user->name} is now linked to {$user->fresh()->department?->name}.");
    }

    private function isDepartmental(?string $role): bool
    {
        return in_array($role, User::DEPARTMENTAL_ROLES, true);
    }

    private function isRegional(?string $role): bool
    {
        return in_array($role, User::REGIONAL_ROLES, true);
    }

    /** The active account holding the role (in the department, for a departmental role; in the region, for a regional one). */
    private function activeHolder(?string $role, ?int $departmentId = null, ?int $except = null, ?int $regionId = null): ?User
    {
        if (in_array($role, User::MULTI_SEAT_ROLES, true)) {
            return null;
        }

        return User::query()->role($role)->where('is_active', true)
            ->when($this->isDepartmental($role), fn ($q) => $q->where('department_id', $departmentId))
            ->when($this->isRegional($role), fn ($q) => $q->where('region_id', $regionId))
            ->when($except, fn ($q, $id) => $q->whereKeyNot($id))
            ->first();
    }

    public function unlock(int $id): void
    {
        $this->guard();
        User::query()->findOrFail($id)->forceFill(['locked_until' => null, 'failed_login_attempts' => 0])->save();
        $this->toast('Account unlocked.');
    }

    /** PAKA-RANGI §5.4.1: a confirm popup, not wire:confirm. */
    public function confirmReset(int $id): void
    {
        $this->resetId = $id;
        $this->showReset = true;
    }

    public function resetPassword(): void
    {
        $this->guard();
        $user = User::query()->findOrFail($this->resetId);
        $this->reset(['showReset', 'resetId']);
        $password = Str::password(16);
        $user->forceFill(['password' => $password, 'locked_until' => null, 'failed_login_attempts' => 0])->save();
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        app(AuditLogger::class)->record($user, 'password_reset_by_chief_of_staff');

        $this->oneTimePassword = $password;
        $this->oneTimeFor = $user->email;
    }

    /** Emails the user a link to set their own password, so no one else learns it. Their current password still works until they do. */
    public function sendPasswordLink(int $id): void
    {
        $this->guard();
        $user = User::query()->findOrFail($id);

        if ($this->mailPasswordLink($user)) {
            $this->toast("A link to set a new password has been emailed to {$user->email}.");
        }
    }

    private function mailPasswordLink(User $user, ?string $access = null): bool
    {
        try {
            $user->sendPasswordLink($access);
        } catch (Throwable $e) {
            report($e);
            $this->toast("The email to {$user->email} could not be sent. Share a one-time password instead, or ask them to use \"Forgot password?\".", 'error');

            return false;
        }

        return true;
    }

    public function resetTwoFactor(int $id): void
    {
        $this->guard();
        $user = User::query()->findOrFail($id);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        app(AuditLogger::class)->record($user, 'two_factor_reset');
        $this->toast("{$user->name} must set up two-factor authentication again at next sign-in.");
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'roleFilter', 'securityFilter', 'departmentFilter']);
        $this->statusFilter = 'active';
    }

    /** Whether an account passes the search and the filters. */
    private function matches(User $u): bool
    {
        $term = mb_strtolower(trim($this->search));
        $role = $u->roleName();

        return match ($this->statusFilter) {
            'active' => $u->is_active,
            'inactive' => ! $u->is_active,
            default => true,
        }
        && ($this->roleFilter === '' || $role === $this->roleFilter)
        && ($this->departmentFilter === '' || (string) $u->department_id === $this->departmentFilter)
        && match ($this->securityFilter) {
            'no_2fa' => ! $u->two_factor_confirmed_at,
            'locked' => $u->isLocked(),
            'never' => $u->last_login_at === null,
            'no_mobile' => $u->mobileNumber() === null,
            default => true,
        }
        && ($term === '' || str_contains(mb_strtolower(implode(' ', [$u->name, $u->email, $u->staff?->name, $u->staff?->email, $u->phone, $u->mobileNumber(), $u->department?->name, $u->region?->name, $role ? User::ROLES[$role] : ''])), $term));
    }

    public function render(): View
    {
        $users = User::query()->with(['roles', 'department', 'region', 'staff'])->get();
        $order = array_flip(array_keys(User::ROLES));
        $active = $users->where('is_active', true);
        $search = trim($this->staffSearch);
        $holder = $this->showCreate && $this->role && ! $this->isRegional($this->role)
            ? $this->activeHolder($this->role, $this->isDepartmental($this->role) && $this->department_id !== '' ? (int) $this->department_id : null)
            : null;

        return view('livewire.users', [
            'accounts' => $users->filter(fn (User $u) => $this->matches($u))
                ->sortBy([[fn (User $a, User $b) => ($order[$a->roleName()] ?? 99) <=> ($order[$b->roleName()] ?? 99)], ['is_active', 'desc'], [fn (User $a, User $b) => strcmp((string) ($a->department?->name ?? $a->region?->name), (string) ($b->department?->name ?? $b->region?->name))], ['name', 'asc']])
                ->values(),
            'counts' => [
                'active' => $active->count(),
                'no2fa' => $active->filter(fn (User $u) => ! $u->two_factor_confirmed_at)->count(),
                'locked' => $active->filter(fn (User $u) => $u->isLocked())->count(),
                'never' => $active->filter(fn (User $u) => $u->last_login_at === null)->count(),
                'inactive' => $users->where('is_active', false)->count(),
            ],
            'vacant' => collect(User::ROLES)->except([...User::DEPARTMENTAL_ROLES, ...User::REGIONAL_ROLES])->filter(fn ($label, $role) => $active->doesntContain(fn (User $u) => $u->roleName() === $role)),
            'filtered' => $this->search !== '' || $this->roleFilter !== '' || $this->departmentFilter !== '' || $this->securityFilter !== '' || $this->statusFilter !== 'active',
            'departments' => Department::query()->active()->ordered()->get(['id', 'name']),
            'staffMatches' => mb_strlen($search) >= 2 ? app(StaffVisibility::class)->forPicker(Staff::query()->active(), Auth::user(), $search)->with('department')->orderBy('name')->limit(8)->get() : collect(),
            'pickedStaff' => $this->staff_id ? Staff::query()->with('department')->find($this->staff_id) : null,
            'currentHolder' => $holder,
            'linkedAccount' => $this->showCreate && $this->staff_id ? User::query()->where('staff_id', $this->staff_id)->first() : null,
        ]);
    }
}
