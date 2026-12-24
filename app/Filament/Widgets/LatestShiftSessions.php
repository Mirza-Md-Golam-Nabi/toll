<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ShiftSessions\ShiftSessionResource;
use App\Filament\Support\Columns;
use App\Models\ShiftSession;
use App\Support\Toll;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * The ten most recent shift sessions, at the very top of the dashboard,
 * shown to the super admin only.
 */
class LatestShiftSessions extends TableWidget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '30s';

    public static function canView(): bool
    {
        return (bool) Toll::user()?->isSuperAdmin();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Shift sessions'))
            ->query(fn () => ShiftSession::query()
                ->with(['shift:id,name', 'user:id,name', 'booth:id,code'])
                ->latest('opened_at')
                ->limit(10))
            ->paginated(false)
            ->columns([
                TextColumn::make('shift.name')->label('Shift')->weight('semibold'),
                TextColumn::make('user.name')->label('Operator'),
                TextColumn::make('booth.code')->label('Booth')->badge()->color('gray'),
                Columns::dateTime('opened_at', 'Opened at')->sortable(false),
                Columns::dateTime('closed_at', 'Closed at')->sortable(false)->placeholder('—'),
                Columns::badge('status', 'Status'),
                TextColumn::make('transaction_count')->label('Vehicles')->alignCenter()->placeholder('—'),
                Columns::money('expected_cash', 'Expected cash')->sortable(false),
                Columns::money('declared_cash', 'Collected cash')->sortable(false)->placeholder(__('Not entered')),
                Columns::money('cash_difference', 'Difference')->sortable(false)
                    ->color(fn ($state): string => match (true) {
                        $state === null => 'gray',
                        (float) $state < 0 => 'danger',
                        (float) $state > 0 => 'warning',
                        default => 'success',
                    }),
            ])
            ->recordUrl(fn (ShiftSession $record): string => ShiftSessionResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                Action::make('all')
                    ->label(__('View all'))
                    ->url(ShiftSessionResource::getUrl())
                    ->link(),
            ]);
    }
}
