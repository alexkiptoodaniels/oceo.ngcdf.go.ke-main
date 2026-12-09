<?php

use App\Enums\DecisionType;
use App\Enums\ParticipantRole;
use App\Exceptions\ActivityWorkflowException;
use App\Livewire\Activities\Show;
use App\Livewire\Settings\Reference;
use App\Models\BoardDirector;
use App\Models\DsaRate;
use App\Services\ActivityEditor;
use App\Services\ActivityLifecycle;
use App\Services\ParticipantChecks;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    DsaRate::create(['job_grade' => '5', 'amount' => '8400.00', 'effective_from' => '2020-07-01']);
    $this->cos = chiefOfStaff();
    $this->ceo = ceo();
    $this->editor = app(ActivityEditor::class);
    $this->director = BoardDirector::create(['name' => 'Dr. Jane Mwangi']);

    $this->a = capturedActivity($this->cos, ['title' => 'Activity A', 'start_date' => today()->addDays(30)->toDateString(), 'days' => 5]);
    $this->editor->addExternal($this->a, ['board_director_id' => $this->director->id], ParticipantRole::Member, $this->cos);
    app(ActivityLifecycle::class)->forward($this->a, $this->cos);
    app(ActivityLifecycle::class)->decide($this->a->fresh(), DecisionType::Approved, null, $this->ceo);
});

it('records a registered Director by name and category, as an external participant', function () {
    $p = $this->a->participants()->where('board_director_id', $this->director->id)->first();

    expect($p->is_external)->toBeTrue()
        ->and($p->external_name)->toBe('Dr. Jane Mwangi')
        ->and($p->external_category->value)->toBe('board_member');
});

it('keeps a Director out of another activity on the same days, but lets the Office of the CEO proceed with a reason', function () {
    $hod = headOfDepartment();
    $memo = departmentMemo($hod, ['start_date' => today()->addDays(32)->toDateString(), 'days' => 3]);

    expect(fn () => $this->editor->addExternal($memo, ['board_director_id' => $this->director->id], ParticipantRole::Member, $hod))
        ->toThrow(ActivityWorkflowException::class, 'Dr. Jane Mwangi is not available');

    $b = capturedActivity($this->cos, ['title' => 'Activity B', 'start_date' => today()->addDays(32)->toDateString(), 'days' => 3]);
    expect(fn () => $this->editor->addExternal($b, ['board_director_id' => $this->director->id], ParticipantRole::Member, $this->cos))
        ->toThrow(ActivityWorkflowException::class);

    $this->editor->addExternal($b, ['board_director_id' => $this->director->id, 'conflict_reason' => 'Chairs both sessions'], ParticipantRole::Member, $this->cos);
    expect($b->participants()->where('board_director_id', $this->director->id)->value('conflict_reason'))->toBe('Chairs both sessions');
});

it('allows a Director on a later activity that does not overlap', function () {
    $hod = headOfDepartment();
    $memo = departmentMemo($hod, ['start_date' => today()->addDays(60)->toDateString(), 'days' => 3]);

    $this->editor->addExternal($memo, ['board_director_id' => $this->director->id], ParticipantRole::Member, $hod);

    expect($memo->participants()->where('board_director_id', $this->director->id)->exists())->toBeTrue();
});

it('refuses the same Director twice on one activity and an unregistered or inactive Director', function () {
    $c = capturedActivity($this->cos, ['title' => 'Activity C', 'start_date' => today()->addDays(90)->toDateString(), 'days' => 2]);
    $this->editor->addExternal($c, ['board_director_id' => $this->director->id], ParticipantRole::Member, $this->cos);

    expect(fn () => $this->editor->addExternal($c, ['board_director_id' => $this->director->id], ParticipantRole::Member, $this->cos))
        ->toThrow(ActivityWorkflowException::class, 'already on this activity');

    $this->director->update(['is_active' => false]);
    $d = capturedActivity($this->cos, ['title' => 'Activity D', 'start_date' => today()->addDays(120)->toDateString(), 'days' => 2]);
    expect(fn () => $this->editor->addExternal($d, ['board_director_id' => $this->director->id], ParticipantRole::Member, $this->cos))
        ->toThrow(ActivityWorkflowException::class, 'Choose a Board Director from the list.');
});

it('reports Directors in conflictsFor and in the busy list', function () {
    $busy = app(ParticipantChecks::class)->unavailableDirectors(today()->addDays(31), today()->addDays(33));

    expect($busy)->toHaveKey($this->director->id);
});

it('lists Board directors in Reference data and offers them in the external participant form', function () {
    $admin = ceo();
    Livewire\Livewire::actingAs($admin)->test(Reference::class, ['tab' => 'directors'])
        ->assertSee('Dr. Jane Mwangi');

    $b = capturedActivity($this->cos, ['title' => 'Activity B', 'start_date' => today()->addDays(31)->toDateString(), 'days' => 2]);
    Livewire\Livewire::actingAs($this->cos)->test(Show::class, ['activity' => $b])
        ->call('openExternal')
        ->assertSee('NGCDF Board Director')
        ->assertSee('Dr. Jane Mwangi')
        ->assertSee('already on');
});

it('forwards and approves a memo whose team is wholly external participants', function () {
    $x = capturedActivity($this->cos, ['title' => 'External only', 'start_date' => today()->addDays(200)->toDateString(), 'days' => 2], []);
    $x->participants()->delete();
    $this->editor->addExternal($x->fresh(), ['external_name' => 'Hon. Guest'], ParticipantRole::Member, $this->cos);

    app(ActivityLifecycle::class)->forward($x->fresh(), $this->cos);
    app(ActivityLifecycle::class)->decide($x->fresh(), DecisionType::Approved, null, $this->ceo);

    expect($x->fresh()->status->value)->toBe('approved');
});
