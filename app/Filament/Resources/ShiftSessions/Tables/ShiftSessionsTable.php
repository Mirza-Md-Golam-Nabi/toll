<?php

namespace App\Filament\Resources\ShiftSessions\Tables;

use App\Enums\Permission;
use App\Enums\ShiftStatus;
use App\Filament\Actions\ShiftActions;
use App\Filament\Support\Columns;
use App\Support\Toll;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShiftSessionsTable
{
    public static function configure(Table $table): Table
    {
        $canViewTotals = Toll::userCan(Permission::ViewCollectionTotals);
        $canViewDifference = Toll::userCan(Permission::ViewCashDifference);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['shift:id,name', 'user:id,name', 'booth:id,code']))
            ->defaultSort('opened_at', 'desc')
            ->columns([
                TextColumn::make('shift.name')->label('Shift')->weight('semibold'),
                TextColumn::make('user.name')->label('Operator')->searchable(),
                TextColumn::make('booth.code')->label('Booth')->badge()->color('gray'),
                Columns::dateTime('opened_at', 'Opened at'),
                Columns::dateTime('closed_at', 'Closed at')->placeholder('—'),
                Columns::badge('status', 'Status'),
                TextColumn::make('transaction_count')->label('Vehicles')->alignCenter()->placeholder('—')->visible($canViewTotals),
                Columns::money('expected_cash', 'Expected cash')->visible($canViewTotals),
                Columns::money('declared_cash', 'Collected cash')
                    ->placeholder(__('Not entered'))
                    ->visible($canViewDifference || Toll::userCan(Permission::RecordShiftCash)),
                Columns::money('cash_difference', 'Difference')
                    ->color(fn ($state): string => match (true) {
                        $state === null => 'gray',
                        (float) $state < 0 => 'danger',
                        (float) $state > 0 => 'warning',
                        default => 'success',
                    })
                    ->visible($canViewDifference),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(ShiftStatus::class),
                TernaryFilter::make('awaiting_cash')
                    ->label('Collection')
                    ->placeholder(__('All'))
                    ->trueLabel(__('Not entered'))
                    ->falseLabel(__('Entered'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->awaitingCash(),
                        false: fn (Builder $query): Builder => $query->whereNotNull('declared_cash'),
                    )
                    ->visible(Toll::userCan(Permission::RecordShiftCash)),
                SelectFilter::make('shift_id')->label('Shift')->relationship('shift', 'name'),
                SelectFilter::make('user_id')->label('Operator')->relationship('user', 'name')->preload(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    ShiftActions::close(),
                    ShiftActions::recordCash(),
                    ShiftActions::deleteTickets(),
                    ShiftActions::delete(),
                ])->tooltip(__('Actions')),
            ]);
    }
}
