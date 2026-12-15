<?php

namespace App\Filament\Resources\ShiftSessions\Schemas;

use App\Enums\Permission;
use App\Support\Money;
use App\Support\Toll;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ShiftSessionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (string $name, string $label): TextEntry => TextEntry::make($name)
            ->label($label)
            ->formatStateUsing(fn ($state): string => Money::format($state))
            ->placeholder('—');

        $canViewTotals = Toll::userCan(Permission::ViewCollectionTotals);
        $canViewDifference = Toll::userCan(Permission::ViewCashDifference);

        return $schema
            ->columns(2)
            ->components([
                Section::make(__('Shift'))
                    ->columns(2)
                    ->components([
                        TextEntry::make('shift.name')->label('Shift')->weight('bold'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('user.name')->label('Operator'),
                        TextEntry::make('booth.name')->label('Booth'),
                        TextEntry::make('opened_at')->label('Opened at')->dateTime('d M Y, h:i A'),
                        TextEntry::make('closed_at')->label('Closed at')->dateTime('d M Y, h:i A')->placeholder('—'),
                    ]),
                Section::make($canViewDifference ? __('Cash reconciliation') : __('Cash'))
                    ->columns(2)
                    ->components([
                        TextEntry::make('transaction_count')->label('Vehicles')->placeholder('—')->visible($canViewTotals),
                        $money('expected_cash', 'Expected cash')->visible($canViewTotals),
                        $money('declared_cash', 'Collected cash')
                            ->placeholder(__('Not entered'))
                            ->visible($canViewDifference || Toll::userCan(Permission::RecordShiftCash)),
                        $money('cash_difference', 'Difference')
                            ->color(fn ($state): string => match (true) {
                                $state === null => 'gray',
                                (float) $state < 0 => 'danger',
                                (float) $state > 0 => 'warning',
                                default => 'success',
                            })
                            ->weight('bold')
                            ->visible($canViewDifference),
                        TextEntry::make('notes')->label('Notes')->placeholder('—'),
                    ]),
            ]);
    }
}
