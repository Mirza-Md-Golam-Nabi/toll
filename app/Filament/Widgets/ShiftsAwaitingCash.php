<?php

namespace App\Filament\Widgets;

use App\Enums\AppMode;
use App\Enums\Permission;
use App\Filament\Actions\ShiftActions;
use App\Filament\Resources\ShiftSessions\ShiftSessionResource;
use App\Filament\Support\Columns;
use App\Support\Toll;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Closed shifts whose collected cash is still to be entered, at the top of the dashboard,
 * so a manager can enter each one with a single click.
 */
class ShiftsAwaitingCash extends TableWidget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '30s';

    public static function canView(): bool
    {
        return Toll::userCan(Permission::RecordShiftCash);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Shifts awaiting collection'))
            ->description(__('Enter how much cash was collected from each closed shift.'))
            ->query(fn (): Builder => ShiftSessionResource::getEloquentQuery()
                ->awaitingCash()
                ->when(AppMode::isCentral(), fn (Builder $query): Builder => $query->whereNotNull('mobile_device_id'))
                ->with(['shift:id,name', 'user:id,name', 'booth:id,code']))
            ->defaultSort('closed_at')
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('Every closed shift has its collection entered.'))
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                TextColumn::make('booth.code')->label('Booth')->badge()->color('gray'),
                TextColumn::make('shift.name')->label('Shift')->weight('semibold'),
                TextColumn::make('user.name')->label('Operator'),
                Columns::dateTime('opened_at', 'Opened at'),
                Columns::dateTime('closed_at', 'Closed at'),
            ])
            ->recordActions([
                ShiftActions::recordCash()->button(),
            ])
            ->headerActions([
                Action::make('all')
                    ->label(__('View all'))
                    ->url(ShiftSessionResource::getUrl())
                    ->visible(ShiftSessionResource::canViewAny())
                    ->link(),
            ]);
    }
}
