<?php

namespace App\Filament\Resources\Booths;

use App\Enums\NavigationGroup;
use App\Filament\Resources\Booths\Pages\ManageBooths;
use App\Filament\Resources\Concerns\TranslatesModelLabels;
use App\Filament\Support\Columns;
use App\Filament\Support\Feedback;
use App\Filament\Support\Fields;
use App\Models\Booth;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BoothResource extends Resource
{
    use TranslatesModelLabels;

    protected static ?string $model = Booth::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('Code')->required()->maxLength(10)->unique(ignoreRecord: true)->placeholder('B01'),
                TextInput::make('name')->label('Name')->required()->maxLength(255),
                TextInput::make('location')->label('Location')->maxLength(255),
                TextInput::make('printer_name')->label('Printer name')->maxLength(255)->placeholder('POS58'),
                Fields::active(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('users'))
            ->columns([
                TextColumn::make('code')->label('Code')->badge()->color('primary')->searchable()->sortable(),
                TextColumn::make('name')->label('Name')->searchable()->weight('semibold'),
                TextColumn::make('location')->label('Location')->placeholder('—'),
                TextColumn::make('users_count')->label('Users')->alignCenter(),
                Columns::active(),
                Columns::dateTime('last_synced_at', 'Last synced')->placeholder(__('Never')),
            ])
            ->recordActions([
                EditAction::make(),
                self::deleteAction(),
            ]);
    }

    /**
     * Deletes a booth only when nothing refers to it; otherwise the modal explains what does
     * and offers no delete button.
     */
    private static function deleteAction(): DeleteAction
    {
        $isBlocked = fn (Booth $record): bool => (bool) $record->deletionBlockers();

        return DeleteAction::make()
            ->modalHeading(fn (Booth $record): ?string => $isBlocked($record) ? __('This booth cannot be deleted') : null)
            ->modalDescription(fn (Booth $record): ?string => self::deletionBlockedMessage($record))
            ->modalIconColor(fn (Booth $record): ?string => $isBlocked($record) ? 'warning' : null)
            ->modalSubmitAction(fn (Booth $record): ?bool => $isBlocked($record) ? false : null)
            ->modalCancelActionLabel(fn (Booth $record): ?string => $isBlocked($record) ? __('Close') : null)
            ->before(function (DeleteAction $action, Booth $record): void {
                if ($message = self::deletionBlockedMessage($record)) {
                    Feedback::error($message);
                    $action->cancel();
                }
            });
    }

    private static function deletionBlockedMessage(Booth $record): ?string
    {
        $blockers = $record->deletionBlockers();

        if (! $blockers) {
            return null;
        }

        $records = collect($blockers)->map(fn (int $count, string $label): string => "{$label}: {$count}")->implode(', ');

        return __('The booth still has records linked to it (:records). Deactivate it instead to stop using it.', ['records' => $records]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBooths::route('/'),
        ];
    }
}
