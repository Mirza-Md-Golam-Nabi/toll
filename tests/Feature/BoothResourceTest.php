<?php

use App\Filament\Resources\Booths\Pages\ManageBooths;
use App\Models\Booth;
use App\Models\MobileDevice;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->superAdmin()->create());
});

it('deletes a booth nothing refers to', function () {
    $booth = Booth::factory()->create(['code' => 'B99']);

    Livewire::test(ManageBooths::class)
        ->callAction(TestAction::make('delete')->table($booth));

    expect(Booth::find($booth->id))->toBeNull();
});

it('explains instead of deleting a booth that still has mobile devices', function () {
    $booth = Booth::factory()->create(['code' => 'B99']);
    MobileDevice::factory()->create(['booth_id' => $booth->id]);

    Livewire::test(ManageBooths::class)
        ->mountAction(TestAction::make('delete')->table($booth))
        ->assertMountedActionModalSee(__('This booth cannot be deleted'))
        ->callMountedAction()
        ->assertNotified();

    expect(Booth::find($booth->id))->not->toBeNull();
});
