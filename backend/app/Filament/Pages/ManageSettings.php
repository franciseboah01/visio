<?php

namespace App\Filament\Pages;

use App\Models\AppSetting;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Offres & Paramètres';

    protected static ?string $navigationLabel = 'Paramètres généraux';

    protected static ?string $title = 'Paramètres généraux Visio';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.manage-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'trial_days' => AppSetting::trialDays(),
            'grace_days' => AppSetting::graceDays(),
            'max_devices_per_user' => AppSetting::maxDevicesPerUser(),
            'currency' => (string) AppSetting::getValue('currency', 'XOF'),
            'payment_instructions' => (string) AppSetting::getValue('payment_instructions', ''),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Essai gratuit, prolongation et appareils')
                    ->description('Ces paramètres contrôlent le cycle de vie des abonnements et la limite de connexion simultanée.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('trial_days')
                            ->label("Période d'essai (jours)")
                            ->helperText("0 pour désactiver l'essai gratuit à l'inscription.")
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(365)
                            ->required(),
                        TextInput::make('grace_days')
                            ->label('Prolongation après expiration (jours)')
                            ->helperText('Jours de grâce avant coupure totale.')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(60)
                            ->required(),
                        TextInput::make('max_devices_per_user')
                            ->label('Appareils simultanés max')
                            ->helperText('Limite par compte (défaut : 2).')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(10)
                            ->required(),
                    ]),
                Section::make('Paiement & Devise')
                    ->schema([
                        TextInput::make('currency')
                            ->label('Code devise')
                            ->default('XOF')
                            ->maxLength(10)
                            ->required(),
                        Textarea::make('payment_instructions')
                            ->label('Instructions de paiement affichées aux clients')
                            ->rows(4)
                            ->maxLength(2000),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        AppSetting::setValue('trial_days', (int) $state['trial_days'], 'integer');
        AppSetting::setValue('grace_days', (int) $state['grace_days'], 'integer');
        AppSetting::setValue('max_devices_per_user', (int) $state['max_devices_per_user'], 'integer');
        AppSetting::setValue('currency', trim((string) $state['currency']), 'string');
        AppSetting::setValue('payment_instructions', (string) ($state['payment_instructions'] ?? ''), 'string');

        Notification::make()
            ->title('Paramètres enregistrés')
            ->success()
            ->send();
    }
}
