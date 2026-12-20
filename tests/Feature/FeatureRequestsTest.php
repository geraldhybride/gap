<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Filament\Pages\Changelog;
use App\Filament\Resources\FeatureRequests\Pages\ManageFeatureRequests;
use App\Livewire\QuickIdea;
use App\Models\FeatureRequest;
use App\Support\ChangelogDeliveries;
use App\Support\DashboardCards;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.8.11 : demandes de fonctionnalités pour GAP (écran Demandes, bouton Idée, livraison par le journal). */
class FeatureRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_requests_screen_creates_a_request_and_shows_it_in_the_open_tab(): void
    {
        $this->signIn();

        $this->get('/demandes')->assertOk()->assertSee('Demandes de fonctionnalités')->assertSee('Ouvertes');

        Livewire::test(ManageFeatureRequests::class)
            ->callAction('create', ['title' => 'Filtrer la semaine par client', 'description' => 'Pour préparer un rendez-vous.', 'section' => 'tasks', 'priority' => 2])
            ->assertHasNoActionErrors();

        $request = FeatureRequest::sole();
        $this->assertSame(RequestStatus::Requested, $request->status);
        $this->assertSame(['tasks', 'Tâches', 'Normale', 'app', 'Gérald Test'], [$request->section, $request->sectionLabel(), $request->priorityLabel(), $request->source, $request->author]);

        Livewire::test(ManageFeatureRequests::class)->assertCanSeeTableRecords([$request])
            ->set('activeTab', 'livrees')->assertCanNotSeeTableRecords([$request]);
    }

    public function test_status_steps_are_dated_and_reopening_clears_them(): void
    {
        $this->signIn();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00'));
        $request = FeatureRequest::create(['title' => 'Idée', 'section' => 'general']);

        Livewire::test(ManageFeatureRequests::class)->callAction(TestAction::make('accept')->table($request));
        $this->assertSame(RequestStatus::Accepted, $request->refresh()->status);
        $this->assertNotNull($request->accepted_at);

        $this->travel(1)->hours();
        Livewire::test(ManageFeatureRequests::class)->callAction(TestAction::make('start')->table($request));
        Livewire::test(ManageFeatureRequests::class)->callAction(TestAction::make('deliver')->table($request), ['delivered_version' => '0.9.0']);
        $request->refresh();
        $this->assertSame([RequestStatus::Delivered, '0.9.0'], [$request->status, $request->delivered_version]);
        $this->assertSame('10:00', $request->accepted_at->format('H:i'), 'Une étape franchie garde sa date.');
        $this->assertSame(['Déposée', 'Acceptée', 'Commencée', 'Livrée en 0.9.0'], array_column($request->timeline(), 'label'));

        Livewire::test(ManageFeatureRequests::class)->set('activeTab', 'livrees')->callAction(TestAction::make('reopen')->table($request));
        $request->refresh();
        $this->assertSame(RequestStatus::Requested, $request->status);
        $this->assertNull($request->accepted_at);
        $this->assertNull($request->delivered_version);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $this->signIn();
        $request = FeatureRequest::create(['title' => 'Idée', 'section' => 'general']);

        Livewire::test(ManageFeatureRequests::class)
            ->callAction(TestAction::make('reject')->table($request), ['rejection_reason' => ''])
            ->assertHasActionErrors(['rejection_reason' => 'required']);
        Livewire::test(ManageFeatureRequests::class)
            ->callAction(TestAction::make('reject')->table($request), ['rejection_reason' => 'Fait doublon avec les notes.']);

        $request->refresh();
        $this->assertSame(RequestStatus::Rejected, $request->status);
        $this->assertNotNull($request->rejected_at);
        $this->assertSame('Fait doublon avec les notes.', $request->rejection_reason);
    }

    public function test_a_version_of_the_changelog_citing_a_request_delivers_it(): void
    {
        $first = FeatureRequest::create(['title' => 'Première', 'section' => 'general']);
        $second = FeatureRequest::create(['title' => 'Seconde', 'section' => 'general']);
        $rejected = FeatureRequest::create(['title' => 'Refusée', 'section' => 'general', 'status' => RequestStatus::Rejected, 'rejection_reason' => 'Non.']);

        $journal = <<<MD
# Journal des modifications

## 0.9.1 — 2 janvier 2027 à 10 h 00

### Corrections
- Retouche de la demande n° {$first->id}.

## 0.9.0 — 1er janvier 2027 à 9 h 00

### Ajouts
- Livre les demandes n° {$first->id} et {$second->id}, ainsi que la demande n° {$rejected->id}.
MD;

        $this->assertSame([$first->id => '0.9.0', $second->id => '0.9.0', $rejected->id => '0.9.0'], ChangelogDeliveries::mentions($journal));

        $delivered = ChangelogDeliveries::deliver($journal);

        $this->assertCount(2, $delivered);
        $this->assertSame([RequestStatus::Delivered, '0.9.0'], [$first->refresh()->status, $first->delivered_version]);
        $this->assertSame(RequestStatus::Delivered, $second->refresh()->status);
        $this->assertSame(RequestStatus::Rejected, $rejected->refresh()->status, 'Une demande refusée reste refusée.');
        $this->assertCount(0, ChangelogDeliveries::deliver($journal), 'Relancer ne change plus rien.');
    }

    public function test_the_changelog_page_anchors_versions_and_links_requests(): void
    {
        $request = FeatureRequest::create(['title' => 'Idée liée', 'section' => 'general']);

        $html = Changelog::linkRequests(Changelog::anchorVersions("<h2>0.9.0 — 1er janvier 2027</h2>\n<li>Livre la demande n° {$request->id} et la demande n° 999.</li>"));

        $this->assertStringContainsString('<h2 id="v0-9-0">0.9.0', $html);
        $this->assertStringContainsString('demande n° <a href="'.e($request->url()).'" title="Idée liée">'.$request->id.'</a>', $html);
        $this->assertStringContainsString('demande n° 999.', $html, 'Une demande inconnue reste du texte.');
    }

    public function test_the_idea_button_files_a_request_with_the_current_section(): void
    {
        $this->signIn();

        $this->get('/demandes')->assertSee('Une idée pour GAP');

        Livewire::test(QuickIdea::class)
            ->call('open', 'notes')
            ->assertActionMounted('quickIdea')
            ->assertSchemaStateSet(['section' => 'notes'])
            ->setActionData(['title' => 'Joindre un e-mail à une note', 'section' => 'notes'])
            ->callMountedAction();

        $this->assertSame(['Joindre un e-mail à une note', 'notes'], [FeatureRequest::sole()->title, FeatureRequest::sole()->section]);

        Livewire::test(QuickIdea::class)->call('open', 'inconnue')->assertSchemaStateSet(['section' => 'general']);
    }

    public function test_the_dashboard_card_lists_ideas_to_sort(): void
    {
        $this->signIn();
        FeatureRequest::create(['title' => 'Idée à trier', 'section' => 'notes']);
        FeatureRequest::create(['title' => 'Idée acceptée', 'section' => 'general', 'status' => RequestStatus::Accepted]);

        $this->assertContains('requests', DashboardCards::DEFAULT);
        $this->get('/')->assertOk()->assertSee('Idées à trier')->assertSee('Idée à trier')->assertDontSee('Idée acceptée')
            ->assertSee('1 acceptée ou en cours', false);
    }
}
