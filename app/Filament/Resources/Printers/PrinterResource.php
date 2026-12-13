<?php

namespace App\Filament\Resources\Printers;

use App\Enums\AppMode;
use App\Enums\NavigationGroup;
use App\Enums\PrinterConnection;
use App\Filament\Resources\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Printers\Pages\ManagePrinters;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Models\Printer;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Receipt printers of the booths. The paper size set here is used by every phone that
 * prints on the printer; which phone uses which printer is chosen on the Phones page.
 */
class PrinterResource extends Resource
{
    use TranslatesModelLabels;

    protected static ?string $model = Printer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?int $navigationSort = 36;

    public static function shouldRegisterNavigation(): bool
    {
        return AppMode::isCentral() && parent::shouldRegisterNavigation();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('booth_id')->label('Booth')->relationship('booth', 'name')->preload()->required()->native(false),
                TextInput::make('name')->label('Name')->required()->maxLength(100)->placeholder('P1 - Counter 1'),
                Select::make('connection_type')
                    ->label('Connection')
                    ->options(PrinterConnection::class)
                    ->default(PrinterConnection::Ble)
                    ->required()
                    ->native(false)
                    ->helperText(__('Phones cannot reach LAN / WiFi printers directly; choose RawBT for them.')),
                TextInput::make('address')
                    ->label('Bluetooth name / IP address')
                    ->maxLength(255)
                    ->placeholder('BlueTooth Printer / 192.168.1.201:9100')
                    ->helperText(__('Shown on the phone so the operator connects to the right printer.')),
                TextInput::make('paper_width')
                    ->label('Paper width')
                    ->numeric()
                    ->integer()
                    ->minValue(40)
                    ->maxValue(120)
                    ->suffix('mm')
                    ->default(Printer::DEFAULT_PAPER_WIDTH)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, $state) => filled($state) && $set('chars_per_line', Printer::suggestedCharsPerLine((int) $state)))
                    ->helperText(__('Standard rolls: 58 or 80 mm.')),
                TextInput::make('chars_per_line')
                    ->label('Characters per line')
                    ->numeric()
                    ->integer()
                    ->minValue(16)
                    ->maxValue(96)
                    ->default(Printer::DEFAULT_CHARS_PER_LINE)
                    ->required()
                    ->helperText(__('Filled in from the paper width (58 mm = 32, 80 mm = 48). Change it only if the receipt lines wrap or look short.')),
                Fieldset::make(__('Blank lines (thermal print)'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        self::spaceInput('feed_top', 'Before the receipt', Printer::DEFAULT_FEED_TOP, 'lines'),
                        self::spaceInput('feed_bottom', 'After the receipt', Printer::DEFAULT_FEED_BOTTOM, 'lines')
                            ->helperText(__('Fed before the paper is cut or torn off.')),
                    ]),
                Fieldset::make(__('Page padding (browser print)'))
                    ->columns(['default' => 2, 'md' => 4])
                    ->columnSpanFull()
                    ->schema([
                        self::spaceInput('padding_top', 'Top', Printer::DEFAULT_PADDING, 'mm'),
                        self::spaceInput('padding_bottom', 'Bottom', Printer::DEFAULT_PADDING, 'mm'),
                        self::spaceInput('padding_left', 'Left', Printer::DEFAULT_PADDING, 'mm'),
                        self::spaceInput('padding_right', 'Right', Printer::DEFAULT_PADDING, 'mm'),
                    ]),
                Toggle::make('auto_cut')->label('Cut paper after each receipt')->default(true),
                Toggle::make('print_qr')->label('Print QR code')->default(true),
                Fields::active(),
            ]);
    }

    /** A whole number of blank lines or mm around the receipt, 0 to 20. */
    private static function spaceInput(string $name, string $label, int $default, string $unit): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->integer()
            ->minValue(0)
            ->maxValue(20)
            ->suffix(__($unit))
            ->default($default)
            ->required();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('booth:id,code,name')->withCount('mobileDevices'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('booth.code')->label('Booth')->badge()->color('primary')->sortable(),
                TextColumn::make('name')->label('Name')->searchable()->weight('semibold'),
                Columns::badge('connection_type', 'Connection'),
                TextColumn::make('address')->label('Bluetooth name / IP address')->placeholder('—'),
                TextColumn::make('paper_width')->label('Paper width')->suffix(' mm')->alignCenter(),
                TextColumn::make('chars_per_line')->label('Characters per line')->alignCenter(),
                TextColumn::make('mobile_devices_count')->label('Phones')->alignCenter(),
                Columns::active(),
            ])
            ->filters([
                SelectFilter::make('booth_id')->label('Booth')->relationship('booth', 'name')->preload(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePrinters::route('/'),
        ];
    }
}
