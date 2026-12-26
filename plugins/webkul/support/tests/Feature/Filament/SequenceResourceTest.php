<?php

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Support\Filament\Resources\SequenceResource;
use Webkul\Support\Filament\Resources\SequenceResource\Pages\ManageSequences;
use Webkul\Support\Models\Sequence;

require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';

beforeEach(function () {
    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    $this->sequence = Sequence::query()->create([
        'code'            => 'test.sequence.access',
        'name'            => 'Test sequence access',
        'padding'         => 5,
        'next_number'     => 1,
        'step'            => 1,
        'reset_frequency' => 'never',
    ]);
});

it('hides sequences from users without the sequence permission', function () {
    FilamentHelper::actingAs(['view_any_support_currency']);

    expect(SequenceResource::canAccess())->toBeFalse()
        ->and(SequenceResource::canCreate())->toBeFalse()
        ->and(SequenceResource::canEdit($this->sequence))->toBeFalse()
        ->and(SequenceResource::canDelete($this->sequence))->toBeFalse()
        ->and(SequenceResource::canDeleteAny())->toBeFalse();

    Livewire::test(ManageSequences::class)->assertForbidden();
});

it('lists sequences without write actions for users who may only view them', function () {
    FilamentHelper::actingAs(['view_any_support_sequence']);

    Livewire::test(ManageSequences::class)
        ->assertOk()
        ->searchTable($this->sequence->code)
        ->assertCanSeeTableRecords([$this->sequence])
        ->assertActionHidden('create')
        ->assertActionHidden(TestAction::make(EditAction::class)->table($this->sequence))
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($this->sequence))
        ->assertActionHidden(TestAction::make(DeleteBulkAction::class)->table()->bulk());
});

it('offers every action to users with the sequence permissions', function () {
    FilamentHelper::actingAs([
        'view_any_support_sequence',
        'create_support_sequence',
        'update_support_sequence',
        'delete_support_sequence',
        'delete_any_support_sequence',
    ]);

    Livewire::test(ManageSequences::class)
        ->assertOk()
        ->searchTable($this->sequence->code)
        ->assertActionVisible('create')
        ->assertActionVisible(TestAction::make(EditAction::class)->table($this->sequence))
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($this->sequence))
        ->assertActionVisible(TestAction::make(DeleteBulkAction::class)->table()->bulk());
});
