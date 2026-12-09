<?php

use App\Livewire\Users;
use App\Models\Department;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\AccountAccessGranted;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

it('creates a Head of Department account from the staff list, picking up their email, mobile and department', function () {
    $supplyChain = Department::query()->where('name', 'Supply Chain')->firstOrFail();
    $officer = Staff::factory()->create(['name' => 'Grace Example', 'email' => 'grace.example@ngcdf.go.ke', 'phone' => '+254733444555', 'department_id' => $supplyChain->id]);

    Livewire::actingAs(chiefOfStaff())->test(Users::class)
        ->call('openCreate', 'hod')
        ->set('staffSearch', 'Grace')
        ->assertSee('Grace Example')
        ->call('pickStaff', $officer->id)
        ->assertSet('email', 'grace.example@ngcdf.go.ke')
        ->assertSet('phone', '+254733444555')
        ->assertSet('department_id', (string) $supplyChain->id)
        ->call('create')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'grace.example@ngcdf.go.ke')->sole())
        ->staff_id->toBe($officer->id)
        ->department_id->toBe($supplyChain->id)
        ->mobileNumber()->toBe('+254733444555');
});

it('allows one account per officer and only a Kenyan mobile number', function () {
    $officer = Staff::factory()->create();
    headOfDepartment()->update(['staff_id' => $officer->id]);

    Livewire::actingAs(chiefOfStaff())->test(Users::class)
        ->call('openCreate', 'assistant_chief_of_staff')
        ->set('name', 'Someone Else')
        ->set('email', 'someone@ngcdf.go.ke')
        ->set('staff_id', $officer->id)
        ->set('phone', '020 123 4567')
        ->call('create')
        ->assertHasErrors(['staff_id' => 'unique', 'phone']);
});

it('sets the mobile number of an existing account from its contact popup', function () {
    $hod = headOfDepartment();

    Livewire::actingAs(chiefOfStaff())->test(Users::class)
        ->call('openContact', $hod->id)
        ->set('phone', '0711 222 333')
        ->call('saveContact')
        ->assertHasNoErrors();

    expect($hod->fresh()->phone)->toBe('+254711222333');
});

it('emails a user a link to set a new password, leaving their current password in place', function () {
    Notification::fake();
    $hod = headOfDepartment();
    $password = $hod->password;

    Livewire::actingAs(chiefOfStaff())->test(Users::class)->call('sendPasswordLink', $hod->id)->assertHasNoErrors();

    Notification::assertSentTo($hod, AccountAccessGranted::class);
    expect($hod->fresh()->password)->toBe($password);
    Livewire::actingAs($hod)->test(Users::class)->call('sendPasswordLink', $hod->id)->assertForbidden();
});

it('appoints a new Assistant Chief of Staff in place of the current one, only when asked to replace, and never the signed-in account', function () {
    $old = assistant();
    $cos = chiefOfStaff();

    $page = Livewire::actingAs($cos)->test(Users::class)->call('openCreate', 'assistant_chief_of_staff')
        ->set('name', 'New Assistant')->set('email', 'newasst@ngcdf.go.ke')
        ->call('create')->assertHasErrors(['role']);
    expect($old->fresh()->is_active)->toBeTrue();

    $page->set('replaceHolder', true)->call('create')->assertHasNoErrors();
    $new = User::query()->where('email', 'newasst@ngcdf.go.ke')->sole();
    expect($new->roleName())->toBe('assistant_chief_of_staff')->and($new->is_active)->toBeTrue()->and($old->fresh()->is_active)->toBeFalse()->and($old->fresh()->roleName())->toBe('assistant_chief_of_staff');

    // The signed-in holder cannot replace themselves.
    Livewire::actingAs($cos)->test(Users::class)->call('openCreate', 'chief_of_staff')->set('name', 'Self Swap')->set('email', 'swap@ngcdf.go.ke')->set('replaceHolder', true)
        ->call('create')->assertHasErrors(['role']);
    expect($cos->fresh()->is_active)->toBeTrue();
});

it('searches and filters the accounts', function () {
    ceo();
    $hod = headOfDepartment();
    chiefOfStaff();

    Livewire::actingAs(chiefOfStaff())->test(Users::class)
        ->assertSee($hod->name)
        ->set('roleFilter', 'ceo')->assertDontSee($hod->name)
        ->set('roleFilter', '')->set('search', $hod->email)->assertSee($hod->name)->assertDontSee('Chief Executive Officer</p>')
        ->set('search', 'zzzz-no-such')->assertSee('No accounts match')
        ->call('clearFilters')->assertSee($hod->name);
});

it('lets an officer already linked to another account (the default CEO account) get their own CEO account by moving the link', function () {
    $officer = Staff::factory()->create(['name' => 'Benjamin Magut', 'email' => 'bmagut@ngcdf.go.ke', 'phone' => '+254712974966']);
    $default = ceo();
    $default->forceFill(['staff_id' => $officer->id, 'phone' => null])->save();

    $page = Livewire::actingAs(chiefOfStaff())->test(Users::class)->call('openCreate', 'ceo')->call('pickStaff', $officer->id)
        ->call('create')->assertHasErrors(['staff_id']);
    expect(User::query()->where('email', 'bmagut@ngcdf.go.ke')->exists())->toBeFalse();

    $page->set('takeOverStaff', true)->call('create')->assertHasNoErrors();
    $new = User::query()->where('email', 'bmagut@ngcdf.go.ke')->sole();
    expect($new->staff_id)->toBe($officer->id)->and($new->roleName())->toBe('ceo')
        ->and($default->fresh())->staff_id->toBeNull()->is_active->toBeTrue()->phone->toBe('+254712974966');

    // The account is found by the officer's name too, though it carries another name.
    Livewire::actingAs(chiefOfStaff())->test(Users::class)->set('search', 'Magut')->assertSee('bmagut@ngcdf.go.ke');
});
