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
                Section::make($canViewTotals ? __('Cash reconciliation') : __('Cash'))
                    ->columns(2)
                    ->components([
                        $money('opening_cash', 'Opening cash')->visible($canViewTotals),
                        TextEntry::make('transaction_count')->label('Vehicles')->placeholder('—')->visible($canViewTotals),
                        $money('expected_cash', 'Expected cash')->visible($canViewTotals),
                        $money('declared_cash', 'Declared cash'),
                        $money('cash_difference', 'Difference')
                            ->color(fn ($state): string => (float) $state < 0 ? 'danger' : ((float) $state > 0 ? 'warning' : 'success'))
                            ->weight('bold')
                            ->visible($canViewTotals),
                        TextEntry::make('notes')->label('Notes')->placeholder('—'),
                    ]),
            ]);
    }
}
