<?php

namespace Tests\Feature;

use App\Enums\TaskTrack;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TaskBoard;
use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\ClientNotes\Pages\CreateClientNote;
use App\Filament\Resources\ClientNotes\Pages\EditClientNote;
use App\Filament\Resources\ClientNotes\Pages\ManageClientNotes;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\Task;
use App\Models\User;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ClientNotesTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ClientNote::DISK);
        $this->signIn();
        $this->client = Client::create(['name' => 'Mairie de Test']);
    }

    public function test_task_cards_show_the_summary_and_the_linked_notes(): void
    {
        $note = fn (string $title) => ClientNote::create(['client_id' => $this->client->id, 'occurred_on' => '2026-12-01', 'title' => $title, 'body' => '<p>Texte</p>']);
        $task = Task::create(['name' => 'Carte témoin', 'client_id' => $this->client->id, 'track' => TaskTrack::InProduction, 'due_on' => today()->toDateString(), 'summary' => '  ']);

        // Ni résumé (espaces seuls), ni note : aucun picto.
        $this->get(TaskBoard::getUrl())->assertOk()->assertSee('Carte témoin')->assertDontSee('gt-card-btn gt-card-info', false);

        // Une note : lien direct.
        $first = $note('Réunion de lancement');
        $task->update(['summary' => 'Rappeler "Paul" <avant midi>', 'note_ids' => [$first->id]]);
        $this->get(TaskBoard::getUrl())->assertOk()
            ->assertSee('title="Résumé : Rappeler &quot;Paul&quot; &lt;avant midi&gt;"', false)
            ->assertSee('title="Note liée : Réunion de lancement"', false)
            ->assertSee('href="'.ClientNoteResource::getUrl('edit', ['record' => $first]).'"', false);

        // Plusieurs notes : leur nombre.
        $task->update(['note_ids' => [$first->id, $note('Procédure')->id]]);
        $this->get(TaskBoard::getUrl())->assertOk()->assertSee('title="2 notes liées : ', false);
    }

    public function test_a_note_with_formatting_and_a_document_is_saved_and_shown(): void
    {
        Livewire::withQueryParams(['client' => $this->client->id])->test(CreateClientNote::class)
            ->assertSet('data.client_id', $this->client->id)
            ->fillForm([
                'occurred_on' => '2026-12-14',
                'title' => 'Mise à jour des extensions',
                'body' => '<p>Fait <strong>en urgence</strong>, <em>à revoir</em>.</p><script>alert(1)</script>',
                'new_attachments' => [UploadedFile::fake()->create('devis signé.pdf', 120, 'application/pdf')],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(ClientNoteResource::getUrl('edit', ['record' => ClientNote::sole()]));

        $note = ClientNote::sole();
        $this->assertSame($this->client->id, $note->client_id);
        $this->assertSame('2026-12-14', $note->occurred_on->toDateString());
        $this->assertCount(1, $note->attachments);
        $path = $note->attachments[0];
        Storage::disk(ClientNote::DISK)->assertExists($path);
        $this->assertStringStartsWith('notes/'.$this->client->id.'/', $path);
        $this->assertSame('devis signé.pdf', $note->fileName($path));

        $html = $note->bodyHtml();
        $this->assertStringContainsString('<strong>en urgence</strong>', $html);
        $this->assertStringContainsString('<em>à revoir</em>', $html);
        $this->assertStringNotContainsString('<script', $html);

        Livewire::test(ViewClient::class, ['record' => $this->client->id])
            ->assertSee('Historique des interventions (1)')
            ->assertSee('Mise à jour des extensions')
            ->assertSee('devis signé.pdf')
            ->assertSee('14/12/2026');
    }

    public function test_a_note_needs_content_or_a_document(): void
    {
        Livewire::withQueryParams(['client' => $this->client->id])->test(CreateClientNote::class)
            ->fillForm(['occurred_on' => '2026-12-14', 'title' => 'Vide', 'body' => '<p></p>', 'new_attachments' => []])
            ->call('create')
            ->assertHasFormErrors(['body']);

        $this->assertSame(0, ClientNote::count());
    }

    public function test_documents_are_downloaded_under_their_name_by_the_allowed_account_only(): void
    {
        Storage::disk(ClientNote::DISK)->put('notes/1/abc.xlsx', 'contenu');
        $note = $this->client->clientNotes()->create([
            'occurred_on' => '2026-12-14', 'title' => 'Tableau', 'attachments' => ['notes/1/abc.xlsx'],
            'attachment_names' => ['notes/1/abc.xlsx' => 'Budget 2027.xlsx'],
        ]);

        $this->get(route('notes.file', ['note' => $note, 'index' => 0]))
            ->assertOk()->assertDownload('Budget 2027.xlsx');
        $this->get(route('notes.file', ['note' => $note, 'index' => 1]))->assertNotFound();

        $this->actingAs(User::query()->forceCreate(['name' => 'Autre', 'email' => 'autre@example.com']));
        $this->get(route('notes.file', ['note' => $note, 'index' => 0]))->assertRedirect('/login');

        auth()->logout();
        $this->get(route('notes.file', ['note' => $note, 'index' => 0]))->assertRedirect();
    }

    public function test_removed_documents_and_deleted_notes_leave_no_file(): void
    {
        $disk = Storage::disk(ClientNote::DISK);
        $disk->put('notes/1/a.pdf', 'a');
        $disk->put('notes/1/b.pdf', 'b');
        $note = $this->client->clientNotes()->create([
            'occurred_on' => '2026-12-14', 'title' => 'Deux fichiers', 'attachments' => ['notes/1/a.pdf', 'notes/1/b.pdf'],
        ]);

        $note->update(['attachments' => ['notes/1/b.pdf']]);
        $disk->assertMissing('notes/1/a.pdf');
        $disk->assertExists('notes/1/b.pdf');

        Livewire::test(ViewClient::class, ['record' => $this->client->id])
            ->callAction('deleteNote', arguments: ['note' => $note->id]);

        $this->assertSame(0, ClientNote::count());
        $disk->assertMissing('notes/1/b.pdf');
    }

    public function test_the_client_page_opens_notes_on_their_own_page(): void
    {
        $note = $this->client->clientNotes()->create(['occurred_on' => '2026-12-10', 'title' => 'Appel', 'body' => '<p>Avant</p>']);

        Livewire::test(ViewClient::class, ['record' => $this->client->id])
            ->assertActionHasUrl('newNote', ClientNoteResource::getUrl('create', ['client' => $this->client->id]))
            ->assertSee(ClientNoteResource::getUrl('edit', ['record' => $note]), false);

        $this->get(ClientNoteResource::getUrl('edit', ['record' => $note]))->assertOk()
            ->assertSee('Propriétés')->assertSee('Documents')->assertSee('Mairie de Test')
            ->assertSee('notes-editor.js', false);
        $this->get(ClientNoteResource::getUrl('create', ['client' => $this->client->id]))->assertOk()->assertSee('Créer la note');
    }

    public function test_a_note_saves_itself_on_its_page(): void
    {
        $note = $this->client->clientNotes()->create(['occurred_on' => '2026-12-10', 'title' => 'Appel', 'body' => '<p>Avant</p>']);
        $task = $this->client->tasks()->create(['name' => 'Refonte']);
        $note->update(['task_ids' => [$task->id]]);
        $this->travel(5)->minutes();

        $page = Livewire::test(EditClientNote::class, ['record' => $note->id])
            ->assertSet('savedAt', '')
            ->assertSet('data.task_ids', [$task->id])
            ->fillForm(['title' => 'Appel du maire', 'body' => '<p><strong>Après</strong></p>'])
            ->call('autosave')
            ->assertHasNoFormErrors()
            ->assertSet('saveFailed', false)
            ->assertNotSet('savedAt', '');

        $note->refresh();
        $this->assertSame('Appel du maire', $note->title);
        $this->assertStringContainsString('<strong>Après</strong>', $note->bodyHtml());
        $this->assertSame([$task->id], $note->tasks()->pluck('tasks.id')->all(), 'Les tâches liées restent.');

        // Rien de changé : la note n'est pas réécrite.
        $stamp = $note->updated_at;
        $this->travel(5)->minutes();
        $page->call('autosave');
        $this->assertEquals($stamp, $note->fresh()->updated_at);

        // Titre effacé : rien n'est enregistré, l'erreur est signalée.
        $page->fillForm(['title' => ''])->call('autosave')
            ->assertHasFormErrors(['title' => 'required'])
            ->assertSet('saveFailed', true);
        $this->assertSame('Appel du maire', $note->fresh()->title);
    }

    public function test_documents_are_listed_added_and_removed_on_the_note_page(): void
    {
        $disk = Storage::disk(ClientNote::DISK);
        $disk->put('notes/1/a.png', 'image');
        $note = $this->client->clientNotes()->create([
            'occurred_on' => '2026-12-10', 'title' => 'Avec documents', 'body' => '<p>x</p>',
            'attachments' => ['notes/1/a.png'], 'attachment_names' => ['notes/1/a.png' => 'capture.png'],
        ]);

        $page = Livewire::test(EditClientNote::class, ['record' => $note->id])
            ->assertSee('capture.png')->assertSee('Ouvrir')->assertSee('Retirer')
            ->assertSee(route('notes.file', ['note' => $note, 'index' => 0]), false)
            ->fillForm(['new_attachments' => [UploadedFile::fake()->create('devis.pdf', 50, 'application/pdf')]])
            ->call('autosave')
            ->assertHasNoFormErrors()
            ->assertSet('data.new_attachments', []);

        $note->refresh();
        $this->assertCount(2, $note->attachments);
        $this->assertSame('notes/1/a.png', $note->attachments[0]);
        $this->assertSame('devis.pdf', $note->fileName($note->attachments[1]));
        $page->assertSee('devis.pdf');

        $page->call('removeDocument', 0);
        $note->refresh();
        $this->assertCount(1, $note->attachments);
        $this->assertSame('devis.pdf', $note->fileName($note->attachments[0]));
        $disk->assertMissing('notes/1/a.png');
    }

    public function test_linked_tasks_are_the_active_tasks_of_the_chosen_client(): void
    {
        $active = $this->client->tasks()->create(['name' => 'Refonte en cours']);
        $done = $this->client->tasks()->create(['name' => 'Ancienne tâche', 'state' => 'done']);
        $other = Client::create(['name' => 'Autre'])->tasks()->create(['name' => 'Tâche d\'un autre client']);

        Livewire::test(CreateClientNote::class)
            ->assertFormFieldIsDisabled('task_ids')
            ->fillForm(['client_id' => $this->client->id])
            ->assertFormFieldIsEnabled('task_ids')
            ->assertFormFieldExists('task_ids', fn (Select $field) => array_keys($field->getOptions()) === [$active->id]);

        // Une tâche terminée déjà liée reste proposée (sinon elle serait déliée sans le vouloir).
        $note = $this->client->clientNotes()->create(['occurred_on' => '2026-12-10', 'title' => 'Liée', 'body' => '<p>x</p>']);
        $note->update(['task_ids' => [$done->id]]);
        Livewire::test(EditClientNote::class, ['record' => $note->id])
            ->assertSet('data.task_ids', [$done->id])
            ->assertFormFieldExists('task_ids', fn (Select $field) => collect($field->getOptions())->keys()->sort()->values()->all() === collect([$active->id, $done->id])->sort()->values()->all());
        $this->assertNotContains($other->id, [$active->id, $done->id]);
    }

    public function test_checklists_keep_their_state_and_are_shown(): void
    {
        $note = $this->client->clientNotes()->create(['occurred_on' => '2026-12-10', 'title' => 'Cases', 'body' => '<p>x</p>']);
        $body = '<ul data-type="taskList">'
            .'<li data-type="taskItem" data-checked="true"><label><input type="checkbox" checked><span></span></label><div><p>Sauvegarde faite</p></div></li>'
            .'<li data-type="taskItem" data-checked="false"><label><input type="checkbox"><span></span></label><div><p>Prévenir le client</p></div></li>'
            .'</ul>';

        Livewire::test(EditClientNote::class, ['record' => $note->id])
            ->fillForm(['body' => $body])
            ->call('autosave')
            ->assertHasNoFormErrors();

        $saved = (string) $note->fresh()->body;
        $this->assertStringContainsString('data-type="taskList"', $saved);
        $this->assertSame(1, substr_count($saved, 'data-checked="true"'));
        $this->assertSame(1, substr_count($saved, 'data-checked="false"'));

        $html = $note->fresh()->bodyHtml();
        $this->assertStringContainsString('data-type="taskList"', $html);
        $this->assertStringContainsString('Sauvegarde faite', $html);
        $this->assertStringContainsString('Prévenir le client', $html);
    }

    public function test_images_of_the_text_are_erased_with_it(): void
    {
        $disk = Storage::disk(ClientNote::DISK);
        $disk->put('notes/1/images/a.png', 'a');
        $disk->put('notes/1/images/b.png', 'b');
        $note = $this->client->clientNotes()->create([
            'occurred_on' => '2026-12-10', 'title' => 'Captures',
            'body' => '<p>x</p><img data-id="notes/1/images/a.png" src="a"><img data-id="notes/1/images/b.png" src="b">',
        ]);

        $note->update(['body' => '<p>x</p><img data-id="notes/1/images/b.png" src="b">']);
        $disk->assertMissing('notes/1/images/a.png');
        $disk->assertExists('notes/1/images/b.png');

        $note->delete();
        $disk->assertMissing('notes/1/images/b.png');
    }

    public function test_a_note_of_another_client_cannot_be_reached(): void
    {
        $other = Client::create(['name' => 'Autre client']);
        $note = $other->clientNotes()->create(['occurred_on' => '2026-12-10', 'title' => 'Secret', 'body' => '<p>x</p>']);

        try {
            Livewire::test(ViewClient::class, ['record' => $this->client->id])
                ->callAction('deleteNote', arguments: ['note' => $note->id]);
            $this->fail('La note d\'un autre client a été atteinte.');
        } catch (ModelNotFoundException) {
            // Attendu : la note n'est cherchée que parmi celles du client affiché.
        }

        $this->assertTrue(ClientNote::whereKey($note->id)->exists());
    }

    public function test_the_notes_section_lists_every_client_and_searches_the_content(): void
    {
        $other = Client::create(['name' => 'Syndicat des eaux']);
        $a = $this->client->clientNotes()->create(['occurred_on' => '2026-12-10', 'title' => 'Appel', 'body' => '<p>Question sur le <strong>certificat SSL</strong></p>']);
        $b = $other->clientNotes()->create(['occurred_on' => '2026-12-12', 'title' => 'Devis reçu', 'attachments' => ['notes/9/x.pdf']]);

        $this->get('/notes')->assertOk()->assertSee('Notes d&#039;intervention', false)
            ->assertSee('Mairie de Test')->assertSee('Syndicat des eaux')->assertSee('certificat SSL');

        Livewire::test(ManageClientNotes::class)
            ->assertCanSeeTableRecords([$b, $a], inOrder: true)
            ->searchTable('certificat')
            ->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);

        Livewire::test(ManageClientNotes::class)
            ->filterTable('client_id', $other->id)
            ->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);

        Livewire::test(ManageClientNotes::class)
            ->filterTable('with_documents', true)
            ->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
    }

    public function test_a_note_is_created_from_the_notes_section_with_its_client(): void
    {
        Livewire::test(ManageClientNotes::class)
            ->assertActionHasUrl('create', ClientNoteResource::getUrl('create'));

        Livewire::test(CreateClientNote::class)
            ->assertSet('data.client_id', null)
            ->fillForm([
                'client_id' => $this->client->id,
                'occurred_on' => '2026-12-14',
                'title' => 'Sauvegarde vérifiée',
                'body' => '<p><em>RAS</em></p>',
                'new_attachments' => [UploadedFile::fake()->create('rapport.docx', 30)],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $note = ClientNote::sole();
        $this->assertSame($this->client->id, $note->client_id);
        $this->assertStringStartsWith('notes/'.$this->client->id.'/', $note->attachments[0]);

        Livewire::test(CreateClientNote::class)
            ->fillForm(['occurred_on' => '2026-12-14', 'title' => 'Sans client', 'body' => '<p>x</p>'])
            ->call('create')
            ->assertHasFormErrors(['client_id' => 'required']);
    }

    public function test_notes_are_put_in_favorites_from_the_list_and_their_page(): void
    {
        $old = ClientNote::create(['client_id' => $this->client->id, 'occurred_on' => '2026-12-01', 'title' => 'Procédure de sauvegarde', 'body' => '<p>Texte</p>']);
        $other = ClientNote::create(['client_id' => $this->client->id, 'occurred_on' => '2026-12-10', 'title' => 'Réunion de chantier', 'body' => '<p>Texte</p>']);
        $updatedAt = $old->updated_at->toDateTimeString();

        $this->travel(1)->hours();
        Livewire::test(ManageClientNotes::class)
            ->callTableColumnAction('favorite', $old)
            ->set('activeTab', 'favoris')
            ->assertCanSeeTableRecords([$old])
            ->assertCanNotSeeTableRecords([$other]);

        $old->refresh();
        $this->assertTrue($old->isFavorite());
        $this->assertSame($updatedAt, $old->updated_at->toDateTimeString(), 'Un favori ne change pas « modifiée le ».');

        Livewire::test(EditClientNote::class, ['record' => $old->id])
            ->callAction('favorite')
            ->assertNotified('Retirée des favoris');
        $this->assertFalse($old->fresh()->isFavorite());

        Livewire::test(EditClientNote::class, ['record' => $other->id])->callAction('favorite');
        $this->assertTrue($other->fresh()->isFavorite());
    }

    public function test_favorite_notes_are_on_the_home_page(): void
    {
        ClientNote::create(['client_id' => $this->client->id, 'occurred_on' => '2026-12-01', 'title' => 'Procédure de sauvegarde', 'body' => '<p>Texte</p>'])->toggleFavorite();
        ClientNote::create(['client_id' => $this->client->id, 'occurred_on' => '2026-12-02', 'title' => 'Note ordinaire', 'body' => '<p>Texte</p>']);

        $this->get(Dashboard::getUrl())->assertOk()
            ->assertSee('Notes favorites')
            ->assertSee('Procédure de sauvegarde')
            ->assertDontSee('Note ordinaire');
    }
}
