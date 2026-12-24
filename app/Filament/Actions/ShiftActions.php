<?php

namespace App\Filament\Actions;

use App\Enums\Permission;
use App\Filament\Support\Feedback;
use App\Filament\Support\Fields;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use App\Services\RetentionService;
use App\Services\ShiftService;
use App\Support\Toll;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Open / close shift actions shared by the collection screen and the shift sessions list, and the
 * action a manager uses to enter the cash collected from a closed shift.
 */
final class ShiftActions
{
    /** Every shift starts with no opening cash, so the operator only picks the shift. */
    public static function open(): Action
    {
        return Action::make('openShift')
            ->label(__('Open shift'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->size('lg')
            ->modalWidth('md')
            ->schema([
                Select::make('shift_id')
                    ->label('Shift')
                    ->options(fn (): array => Shift::query()->active()->orderBy('sort_order')->get()
                        ->mapWithKeys(fn (Shift $shift) => [$shift->id => "{$shift->name} ({$shift->time_range})"])
                        ->all())
                    ->default(fn () => app(ShiftService::class)->detectShift()?->id)
                    ->required()
                    ->native(false),
            ])
            ->action(fn (array $data, Action $action) => Feedback::attempt(
                fn () => app(ShiftService::class)->open(auth()->user(), Shift::query()->findOrFail($data['shift_id'])),
                __('Shift opened. You can start collecting.'),
                $action,
            ));
    }

    /** Closing asks for nothing: the collected cash is entered afterwards with recordCash(). */
    public static function close(): Action
    {
        return Action::make('closeShift')
            ->label(__('Close shift'))
            ->icon(Heroicon::OutlinedStopCircle)
            ->color('danger')
            ->authorize('close')
            ->requiresConfirmation()
            ->modalDescription(__('Close the shift? No more tickets can be issued in it.'))
            ->action(fn (ShiftSession $record, Action $action) => Feedback::attempt(
                function () use ($record): ShiftSession {
                    /** @var User $user */
                    $user = auth()->user();

                    return app(ShiftService::class)->close($record, $user);
                },
                __('Shift closed.'),
                $action,
            ));
    }

    /**
     * Permanently delete every ticket of a closed shift to free up space. The shift summary and the
     * audit trail are kept, and a running shift can never be cleared.
     */
    public static function deleteTickets(): Action
    {
        return Action::make('deleteTickets')
            ->label(__('Delete tickets'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (ShiftSession $record): bool => ! $record->isOpen() && Toll::userCan(Permission::DeleteTransactions))
            ->requiresConfirmation()
            ->modalHeading(__('Delete the tickets of this shift?'))
            ->modalDescription(__('Every ticket of this shift is permanently deleted to free up space. The shift summary stays. This cannot be undone.'))
            ->modalSubmitActionLabel(__('Delete tickets'))
            ->action(function (ShiftSession $record): void {
                /** @var User $user */
                $user = auth()->user();

                $deleted = app(RetentionService::class)->purgeSession($record, $user);

                Notification::make()
                    ->title(trans_choice(':count ticket deleted.|:count tickets deleted.', $deleted, ['count' => $deleted]))
                    ->success()
                    ->send();
            });
    }

    /**
     * Permanently delete a closed shift session together with all of its tickets. The audit trail
     * keeps a record of it, and a running shift can never be deleted.
     */
    public static function delete(): Action
    {
        return Action::make('deleteSession')
            ->label(__('Delete shift'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('delete')
            ->requiresConfirmation()
            ->modalHeading(__('Delete this shift session?'))
            ->modalDescription(__('The shift session and every ticket in it are permanently deleted. This cannot be undone.'))
            ->modalSubmitActionLabel(__('Delete shift'))
            ->action(function (ShiftSession $record, Action $action): void {
                /** @var User $user */
                $user = auth()->user();

                if (! app(RetentionService::class)->deleteSession($record, $user)) {
                    Feedback::error(__('A running shift cannot be deleted.'));

                    return;
                }

                Notification::make()->title(__('Shift session deleted.'))->success()->send();

                $action->success();
            });
    }

    public static function recordCash(): Action
    {
        return Action::make('recordCash')
            ->label(fn (ShiftSession $record): string => $record->declared_cash === null ? __('Enter collection') : __('Correct collection'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->color(fn (ShiftSession $record): string => $record->declared_cash === null ? 'success' : 'gray')
            ->authorize('recordCash')
            ->modalHeading(fn (ShiftSession $record): string => __('Cash collected from :shift (:operator)', [
                'shift' => $record->shift?->name,
                'operator' => $record->user?->name,
            ]))
            ->modalWidth('md')
            ->fillForm(fn (ShiftSession $record): array => [
                'declared_cash' => $record->declared_cash,
                'notes' => $record->notes,
            ])
            ->schema([
                Fields::money('declared_cash', 'Collected cash')->required()->maxValue(9999999)->autofocus(),
                Textarea::make('notes')->label('Notes')->rows(2)->maxLength(1000),
            ])
            ->action(fn (array $data, ShiftSession $record, Action $action) => Feedback::attempt(
                function () use ($data, $record): ShiftSession {
                    /** @var User $user */
                    $user = auth()->user();

                    return app(ShiftService::class)->recordCash($record, $data['declared_cash'], $data['notes'] ?? null, $user);
                },
                __('Collection saved.'),
                $action,
            ));
    }
}
