<?php

namespace App\Filament\Pages;

use App\Enums\AppMode;
use App\Enums\NavigationGroup;
use App\Enums\Permission;
use App\Enums\ReceiptItem;
use App\Filament\Support\Feedback;
use App\Models\Booth;
use App\Models\TollTransaction;
use App\Services\Receipt\ReceiptData;
use App\Services\Receipt\ReceiptPrinter;
use App\Services\Receipt\ReceiptView;
use App\Services\Sync\SyncService;
use App\Support\Settings as AppSettings;
use App\Support\Toll;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use UnitEnum;

/**
 * Receipt / branding settings plus system status (mode, printer, sync).
 */
class Settings extends Page
{
    protected string $view = 'filament.pages.settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?int $navigationSort = 50;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Toll::userCan(Permission::ManageSettings);
    }

    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    public function getTitle(): string
    {
        return __('Settings');
    }

    public function mount(): void
    {
        $this->form->fill([...AppSettings::all(), 'receipt_items' => $this->savedReceiptItems()]);
    }

    public function hydrate(): void
    {
        $this->ensureReceiptItemsAreListed();
    }

    public function updated(): void
    {
        $this->ensureReceiptItemsAreListed();
    }

    /**
     * A page left open since before an update has no receipt items in its state. Without a list the
     * checkboxes act as one (a single true / false), so every tick would select them all.
     */
    private function ensureReceiptItemsAreListed(): void
    {
        if (! is_array($this->data['receipt_items'] ?? null)) {
            $this->data = [...AppSettings::all(), ...array_filter($this->data ?? [], is_string(...)), 'receipt_items' => $this->savedReceiptItems()];
        }
    }

    /** @return list<string> */
    private function savedReceiptItems(): array
    {
        return explode(',', AppSettings::get('receipt_items'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->disabled(! Toll::canEditMasterData())
            ->components([
                Section::make(__('Receipt & branding'))
                    ->description(__('Shown on the panel header and on every printed receipt.'))
                    ->columns(2)
                    ->components([
                        TextInput::make('bridge_name_bn')->label('Bridge name (Bangla)')->required()->maxLength(120),
                        TextInput::make('bridge_name_en')->label('Bridge name (English)')->required()->maxLength(120),
                        self::nameSizeInput('bridge_name_width', 'Bridge name letter width'),
                        self::nameSizeInput('bridge_name_height', 'Bridge name letter height'),
                        TextInput::make('receipt_lessee')->label('Lessee line')->maxLength(64),
                        TextInput::make('receipt_division')->label('Division line')->maxLength(64),
                        TextInput::make('receipt_header')->label('Receipt header')->required()->maxLength(40),
                        TextInput::make('receipt_footer')->label('Receipt footer')->maxLength(64),
                        TextInput::make('helpline')->label('Helpline')->tel()->maxLength(20),
                        TextInput::make('currency')->label('Currency symbol')->required()->maxLength(5),
                    ]),
                Section::make(__('Printed on the receipt'))
                    ->description(__('Only the ticked items are printed, on phones and booth PCs alike. The printer cannot print Bangla letters, so write the receipt texts in English.'))
                    ->components([
                        CheckboxList::make('receipt_items')
                            ->hiddenLabel()
                            ->validationAttribute(__('Printed on the receipt'))
                            ->options(ReceiptItem::options())
                            ->columns(['default' => 2, 'md' => 3])
                            ->bulkToggleable()
                            ->required(),
                    ]),
                Section::make(__('Data retention'))
                    ->description(__('Old tickets, shift sessions and audit logs are deleted every night to keep the database small.'))
                    ->columns(2)
                    ->components([
                        Toggle::make('retention_enabled')
                            ->label(__('Delete old data automatically'))
                            ->default(true)
                            ->live(),
                        TextInput::make('retention_days')
                            ->label(__('Days of data to keep'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3650)
                            ->suffix(__('days'))
                            ->required(fn (callable $get): bool => (bool) $get('retention_enabled'))
                            ->disabled(fn (callable $get): bool => ! $get('retention_enabled'))
                            ->dehydrated()
                            ->helperText(__('Only this many days of the most recent tickets, shift sessions and audit logs are kept; anything older is deleted. A shift still running from before then is closed and deleted with its tickets.')),
                    ]),
            ]);
    }

    /** Letter size of the bridge name on the receipt, as a multiple of the normal size. */
    private static function nameSizeInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->integer()
            ->minValue(1)
            ->maxValue(ReceiptData::MAX_TITLE_SIZE)
            ->prefix('×')
            ->required()
            ->helperText(__('On the receipt: 1 = normal, up to :max times larger.', ['max' => ReceiptData::MAX_TITLE_SIZE]));
    }

    public function save(): void
    {
        AppSettings::set($this->settingsFrom($this->form->getState()));

        Notification::make()->title(__('Settings saved.'))->success()->send();
    }

    /**
     * Form data as it is stored: the receipt items comma separated, in printing order.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function settingsFrom(array $data): array
    {
        return [...$data, 'receipt_items' => implode(',', array_intersect(ReceiptItem::values(), $data['receipt_items'] ?? []))];
    }

    /** @return array<string, string> */
    public function systemInfo(): array
    {
        return [
            __('Mode') => AppMode::isCentral() ? __('Central server') : __('Booth'),
            __('Booth code') => (string) config('toll.booth_code'),
            __('Booth') => Booth::current()?->name ?? '—',
            __('Printer') => config('toll.printer.driver') === 'escpos'
                ? 'ESC/POS · '.config('toll.printer.connector').' · '.config('toll.printer.target')
                : __('Browser printing'),
            __('Central server') => Toll::syncEnabled() ? (string) config('toll.sync.central_url') : __('Not configured'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncNow')
                ->label(__('Sync now'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('info')
                ->visible(fn (): bool => AppMode::isBooth() && Toll::syncEnabled())
                ->action(function (SyncService $sync): void {
                    $result = $sync->run();
                    $result['ok']
                        ? Notification::make()->title(__('Sync completed.'))->success()->send()
                        : Feedback::error($result['message']);
                }),
            Action::make('previewReceipt')
                ->label(__('Receipt preview'))
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->modalDescription(__('A sample ticket with the texts currently in the form, saved or not. Nothing is printed.'))
                ->modalWidth('md')
                ->modalContent(fn (ReceiptView $view): View => $view->previewSettings($this->settingsFrom($this->data ?? [])))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('Close')),
            Action::make('testPrint')
                ->label(__('Test print'))
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (): bool => app(ReceiptPrinter::class)->isDirect())
                ->action(function (ReceiptPrinter $printer): void {
                    $latest = TollTransaction::query()->newestFirst()->first();

                    $latest && $printer->print($latest)
                        ? Notification::make()->title(__('Test receipt printed.'))->success()->send()
                        : Feedback::error(__('Printer not reachable, or no ticket to print yet.'));
                }),
        ];
    }
}
