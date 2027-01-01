<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabase;
use App\Enums\RequestStatus;
use App\Enums\TaskState;
use App\Filament\Pages\Security;
use App\Filament\Resources\FeatureRequests\Pages\ManageFeatureRequests;
use App\Filament\Resources\Tasks\Pages\ManageTasks;
use App\Models\AppSetting;
use App\Models\FeatureRequest;
use App\Models\Task;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.21.0 : liens directs vers une fiche, verrous des tâches planifiées, sauvegarde de la base. */
class ReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private ?string $folder = null;

    protected function tearDown(): void
    {
        if ($this->folder) {
            File::deleteDirectory($this->folder);
        }
        parent::tearDown();
    }

    public function test_a_direct_link_opens_a_record_hidden_by_the_list(): void
    {
        $this->actingAs(User::factory()->create());
        $task = Task::create(['name' => 'Ancienne', 'state' => TaskState::Done]);
        $page = Livewire::test(ManageTasks::class)->assertCanNotSeeTableRecords([$task])->mountTableAction('edit', $task->id);
        $this->assertCount(1, $page->instance()->mountedActions);

        $request = FeatureRequest::query()->forceCreate(['title' => 'Livrée', 'status' => RequestStatus::Delivered, 'source' => 'app', 'section' => 'agents']);
        $page = Livewire::test(ManageFeatureRequests::class)->mountTableAction('view', $request->id);
        $this->assertCount(1, $page->instance()->mountedActions);
    }

    public function test_a_killed_process_never_blocks_a_command_for_a_day(): void
    {
        $events = collect(app(Schedule::class)->events());
        $this->assertNotEmpty($events);
        foreach ($events->filter(fn ($event) => $event->withoutOverlapping) as $event) {
            $this->assertLessThanOrEqual(60, $event->expiresAt, $event->command);
        }
    }

    public function test_the_database_is_saved_without_showing_the_password_and_old_files_go(): void
    {
        $this->folder = sys_get_temp_dir().'/gap-sauvegarde-'.uniqid();
        $this->useMysqlConfig();
        File::ensureDirectoryExists($this->folder);
        File::put($this->folder.'/gap-2026-01-01-032000.sql.gz', 'x');
        touch($this->folder.'/gap-2026-01-01-032000.sql.gz', now()->subDays(40)->getTimestamp());

        Process::fake(function ($process) {
            $this->assertStringNotContainsString('mot-de-passe', implode(' ', $process->command));
            File::put(substr(collect($process->command)->first(fn ($a) => str_starts_with($a, '--result-file=')), 14), "CREATE TABLE x;\n-- Dump completed\n");

            return Process::result();
        });

        $this->backup()->assertSuccessful();
        $files = File::glob($this->folder.'/*');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('Dump completed', gzdecode(File::get($files[0])));
        $this->assertTrue(AppSetting::get(BackupDatabase::SETTING)['ok']);
        $this->actingAs(User::factory()->create());
        Livewire::test(Security::class)->assertSee('Sauvegarde de la base')->assertSee('Ko)');
    }

    public function test_an_incomplete_backup_is_reported_and_keeps_the_old_ones(): void
    {
        $this->folder = sys_get_temp_dir().'/gap-sauvegarde-'.uniqid();
        $this->useMysqlConfig();
        File::ensureDirectoryExists($this->folder);
        File::put($this->folder.'/gap-2026-01-01-032000.sql.gz', 'x');
        touch($this->folder.'/gap-2026-01-01-032000.sql.gz', now()->subDays(40)->getTimestamp());
        Process::fake(['*' => Process::result()]); // fichier vide

        $this->backup()->assertFailed();
        $this->assertCount(1, File::glob($this->folder.'/*'));
        $this->assertFalse(AppSetting::get(BackupDatabase::SETTING)['ok']);
    }

    private function useMysqlConfig(): void
    {
        config(['gap.backup.path' => $this->folder]);
    }

    /** La base des tests reste SQLite : seul le réglage lu par la commande est celui de MySQL. */
    private function backup(): PendingCommand
    {
        config(['database.connections.sqlite.driver' => 'mysql', 'database.connections.sqlite.host' => 'localhost', 'database.connections.sqlite.port' => 3306,
            'database.connections.sqlite.username' => 'gap', 'database.connections.sqlite.password' => 'mot-de-passe']);

        return $this->artisan('sauvegarde:base');
    }
}
