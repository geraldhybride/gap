<?php

namespace App\Filament\Resources\Agents;

use App\Filament\Resources\AgentRuns\AgentRunResource;
use App\Filament\Resources\Agents\Pages\ManageAgents;
use App\Models\Agent;
use App\Models\Client;
use App\Services\Agents\RoutineTrigger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Agents › Registre (0.6.0) : tâches planifiées de claude.ai lancées par GAP (déclencheur API). Jeton chiffré,
 * jamais réaffiché (champ vide à la modification = jeton gardé). Lancer = App\Services\Agents\RoutineTrigger.
 */
class AgentResource extends Resource
{
    protected static ?string $model = Agent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?string $navigationLabel = 'Registre';

    protected static ?string $modelLabel = 'agent';

    protected static ?string $pluralModelLabel = 'agents';

    protected static ?string $slug = 'agents/registre';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Agent')->columns(2)->schema([
                TextInput::make('name')->label('Nom')->required()->maxLength(180)->unique(ignoreRecord: true)
                    ->helperText('Le nom que l\'agent donne en déposant son compte rendu.'),
                Select::make('client_id')->label('Client')->placeholder('Aucun')->native(false)->searchable()
                    ->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id')->all()),
                Textarea::make('role')->label('Rôle')->rows(2)->maxLength(2000)->columnSpanFull()
                    ->placeholder('Ce que fait cette tâche planifiée.'),
            ]),
            Section::make('Déclencheur API de claude.ai')->columns(2)
                ->description('Sur claude.ai/code/routines, ouvrir la tâche, ajouter un déclencheur « API » : copier son adresse (Fire URL) et son jeton, affiché une seule fois.')
                ->schema([
                    TextInput::make('trigger_id')->label('Adresse de lancement (Fire URL)')->required()->maxLength(300)
                        ->placeholder('https://api.anthropic.com/v1/claude_code/routines/trig_…/fire')
                        ->formatStateUsing(fn (?string $state) => $state ? sprintf(RoutineTrigger::ENDPOINT, $state) : $state)
                        ->dehydrateStateUsing(fn (?string $state) => RoutineTrigger::parseTriggerId($state))
                        ->rule(fn () => function (string $attribute, $value, $fail) {
                            RoutineTrigger::parseTriggerId($value) ?? $fail('Adresse attendue : https://api.anthropic.com/v1/claude_code/routines/trig_…/fire');
                        })->columnSpanFull(),
                    TextInput::make('token')->label('Jeton')->password()->revealable(false)->autocomplete('off')
                        ->placeholder(fn (?Agent $record) => $record ? 'Jeton enregistré : laisser vide pour le garder' : 'sk-ant-oat01-…')
                        ->required(fn (?Agent $record) => $record === null)
                        ->formatStateUsing(fn () => null)
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->rule(fn () => function (string $attribute, $value, $fail) {
                            filled($value) && ! RoutineTrigger::validToken($value) && $fail('Jeton attendu : sk-ant-oat01-…');
                        })->columnSpanFull(),
                    Textarea::make('default_text')->label('Texte envoyé à chaque lancement')->rows(3)->maxLength(20000)
                        ->helperText('Facultatif : s\'ajoute à la consigne enregistrée dans claude.ai. GAP ajoute toujours le rappel du dépôt du compte rendu.')
                        ->columnSpanFull(),
                    TextEntry::make('prompt_hint')->label('À coller dans la consigne de la tâche, sur claude.ai')
                        ->state(RoutineTrigger::PROMPT_HINT)
                        ->copyable()->copyMessage('Phrase copiée')
                        ->helperText('Cliquer sur le texte pour le copier. Sans cette phrase, l\'agent peut ignorer le texte envoyé par GAP et son numéro de lancement.')
                        ->columnSpanFull(),
                ]),
            Section::make('Programmation')->columns(2)
                ->description('GAP lance l\'agent lui-même aux jours et à l\'heure choisis (heure de Paris).')
                ->schema([
                    CheckboxList::make('schedule_days')->label('Jours')->options(Agent::DAYS)->columns(4)->bulkToggleable()->columnSpanFull(),
                    TextInput::make('schedule_time')->label('Heure')->placeholder('08:00')->maxLength(5)
                        ->requiredWith('schedule_days')
                        ->rule('regex:/^([01]\d|2[0-3]):[0-5]\d$/'),
                    Toggle::make('enabled')->label('Actif')->default(true)->inline(false)
                        ->helperText('Inactif : plus de lancement programmé ; le lancement à la main reste possible.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'lastRun'])->withCount(['reports as unread_reports' => fn (Builder $q) => $q->whereNull('read_at')]))
            ->columns([
                TextColumn::make('name')->label('Agent')->weight('medium')->searchable()
                    ->description(fn (Agent $record) => $record->role ? str($record->role)->limit(90)->toString() : null),
                TextColumn::make('client.name')->label('Client')->placeholder('—'),
                TextColumn::make('schedule')->label('Programmation')
                    ->state(fn (Agent $record) => $record->scheduleLabel() ?? 'À la main')
                    ->description(fn (Agent $record) => ! $record->enabled ? 'Inactif' : ($record->next_run_at ? 'Prochain : '.$record->next_run_at->format('d/m/Y H:i') : null)),
                TextColumn::make('lastRun.created_at')->label('Dernier lancement')->dateTime('d/m/Y H:i')->placeholder('Jamais')
                    ->description(fn (Agent $record) => $record->lastRun?->statusLabel())
                    ->color(fn (Agent $record) => match ($record->lastRun?->status) {
                        'failed', 'skipped' => 'danger', default => null
                    }),
                TextColumn::make('unread_reports')->label('Non lus')->alignCenter()->badge()
                    ->formatStateUsing(fn (int $state) => $state ?: '')->color('primary'),
            ])
            ->defaultSort('name')
            ->recordActions([
                self::launchAction(),
                EditAction::make()->label('Modifier')->modalWidth('3xl'),
                Action::make('runs')->label('Lancements')->icon(Heroicon::OutlinedQueueList)->color('gray')
                    ->url(fn (Agent $record) => AgentRunResource::getUrl().'?filters[agent_id][value]='.$record->id),
                DeleteAction::make()->label('Supprimer')
                    ->modalDescription('Les lancements de cet agent sont effacés ; ses comptes rendus restent. La tâche planifiée de claude.ai n\'est pas touchée.'),
            ])
            ->emptyStateHeading('Aucun agent')
            ->emptyStateDescription('Ajoutez une tâche planifiée de claude.ai avec l\'adresse et le jeton de son déclencheur API.');
    }

    public static function launchAction(): Action
    {
        return Action::make('launch')->label('Lancer')->icon(Heroicon::OutlinedPlay)->color('primary')
            ->modalHeading(fn (Agent $record) => 'Lancer « '.$record->name.' »')
            ->modalDescription('GAP demande à claude.ai de lancer cette tâche planifiée maintenant. Son compte rendu arrivera dans Agents › Comptes rendus.')
            ->modalSubmitActionLabel('Lancer')
            ->schema([
                Textarea::make('text')->label('Texte pour ce lancement (facultatif)')->rows(4)->maxLength(40000),
            ])
            ->action(function (Agent $record, array $data) {
                $run = app(RoutineTrigger::class)->fire($record, $data['text'] ?? null);
                $run->status === 'launched'
                    ? Notification::make()->success()->title('Agent lancé')
                        ->body('Session ouverte sur claude.ai. Le compte rendu arrivera dans GAP à la fin du travail.')
                        ->actions($run->session_url ? [Action::make('session')->label('Voir la session')->url($run->session_url, true)] : [])
                        ->send()
                    : Notification::make()->danger()->title('Lancement refusé')->body($run->error)->persistent()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageAgents::route('/')];
    }
}
