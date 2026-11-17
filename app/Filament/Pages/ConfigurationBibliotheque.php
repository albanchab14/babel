<?php

namespace App\Filament\Pages;

use App\Models\Reglage;
use App\Services\Babel\BibliothequeLocaleService;
use Babel\Moteur\Moteur;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * @property Schema $form
 */
class ConfigurationBibliotheque extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Configuration';

    protected static ?string $title = 'Configuration de la bibliothèque';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.configuration-bibliotheque';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(Moteur $moteur, BibliothequeLocaleService $bibliotheques): void
    {
        $locale = $bibliotheques->locale($moteur);

        $this->form->fill([
            'identifiant' => $locale->identifiant,
            'empreinte_cle' => $moteur->empreinte(),
            'nom' => $locale->nom,
            'description' => $locale->description ?? '',
            'application_web' => $locale->url_actuelle,
            'inscriptions_ouvertes' => Reglage::find('inscriptions_ouvertes')?->valeur !== '0',
            'api_rate_limit' => (int) (Reglage::find('api_rate_limit')?->valeur ?? 60),
            'duree_lien_visiteur_jours' => (int) (Reglage::find('duree_lien_visiteur_jours')?->valeur ?? config('babel.duree_lien_visiteur_jours', 30)),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identité de la bibliothèque')
                    ->schema([
                        TextInput::make('identifiant')
                            ->label('Identifiant')
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('empreinte_cle')
                            ->label('Empreinte de la clé (BABEL_KEY)')
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('nom')
                            ->label('Nom de la bibliothèque')
                            ->required()
                            ->maxLength(100),
                        Textarea::make('description')
                            ->label('Description')
                            ->maxLength(1000)
                            ->rows(3),
                        TextInput::make('application_web')
                            ->label('URL publique de la bibliothèque')
                            ->url()
                            ->required(),
                    ]),
                Section::make('Réglages du serveur')
                    ->schema([
                        Toggle::make('inscriptions_ouvertes')
                            ->label('Inscriptions ouvertes'),
                        TextInput::make('api_rate_limit')
                            ->label('Limite de débit API (requêtes / minute)')
                            ->numeric()
                            ->minValue(60)
                            ->required(),
                        TextInput::make('duree_lien_visiteur_jours')
                            ->label('Durée des liens courts visiteurs (jours)')
                            ->numeric()
                            ->minValue(1)
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    public function enregistrer(Moteur $moteur, BibliothequeLocaleService $bibliotheques): void
    {
        $etat = $this->form->getState();
        $locale = $bibliotheques->locale($moteur);

        $locale->forceFill([
            'nom' => (string) $etat['nom'],
            'description' => (string) ($etat['description'] ?? ''),
            'url_actuelle' => (string) $etat['application_web'],
        ])->save();

        Reglage::updateOrCreate(
            ['cle' => 'inscriptions_ouvertes'],
            ['valeur' => ! empty($etat['inscriptions_ouvertes']) ? '1' : '0'],
        );
        Reglage::updateOrCreate(
            ['cle' => 'api_rate_limit'],
            ['valeur' => (string) max(60, (int) $etat['api_rate_limit'])],
        );
        Reglage::updateOrCreate(
            ['cle' => 'duree_lien_visiteur_jours'],
            ['valeur' => (string) max(1, (int) $etat['duree_lien_visiteur_jours'])],
        );

        Notification::make()
            ->title('Configuration enregistrée')
            ->success()
            ->send();
    }
}
