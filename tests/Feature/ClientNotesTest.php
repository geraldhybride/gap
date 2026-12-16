<?php

namespace Tests\Feature;

use App\Filament\Resources\ClientNotes\Pages\ManageClientNotes;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\User;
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

    public function test_a_note_with_formatting_and_a_document_is_saved_and_shown(): void
    {
        Livewire::test(ViewClient::class, ['record' => $this->client->id])
            ->callAction('newNote', [
                'occurred_on' => '2026-12-14',
                'title' => 'Mise à jour des extensions',
                'body' => '<p>Fait <strong>en urgence</strong>, <em>à revoir</em>.</p><script>alert(1)</script>',
                'attachments' => [UploadedFile::fake()->create('devis signé.pdf', 120, 'application/pdf')],
            ])
            ->assertHasNoActionErrors();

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
        Livewire::test(ViewClient::class, ['record' => $this->client->id])
            ->callAction('newNote', ['occurred_on' => '2026-12-14', 'title' => 'Vide', 'body' => '<p></p>', 'attachments' => []])
            ->assertHasActionErrors(['body']);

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

    public function test_a_note_is_edited_from_the_client_page(): void
    {
        $note = $this->client->clientNotes()->create(['occurred_on' => '2026-12-10', 'title' => 'Appel', 'body' => '<p>Avant</p>']);

        Livewire::test(ViewClient::class, ['record' => $this->client->id])
            ->callAction('editNote', ['title' => 'Appel du maire', 'body' => '<p><strong>Après</strong></p>'], ['note' => $note->id])
            ->assertHasNoActionErrors();

        $this->assertSame('Appel du maire', $note->fresh()->title);
        $this->assertStringContainsString('<strong>Après</strong>', $note->fresh()->bodyHtml());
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
            ->callAction('create', [
                'client_id' => $this->client->id,
                'occurred_on' => '2026-12-14',
                'title' => 'Sauvegarde vérifiée',
                'body' => '<p><em>RAS</em></p>',
                'attachments' => [UploadedFile::fake()->create('rapport.docx', 30)],
            ])
            ->assertHasNoActionErrors();

        $note = ClientNote::sole();
        $this->assertSame($this->client->id, $note->client_id);
        $this->assertStringStartsWith('notes/'.$this->client->id.'/', $note->attachments[0]);

        Livewire::test(ManageClientNotes::class)
            ->callAction('create', ['occurred_on' => '2026-12-14', 'title' => 'Sans client', 'body' => '<p>x</p>'])
            ->assertHasActionErrors(['client_id' => 'required']);
    }
}
