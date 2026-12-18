<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Time\TimeTracker;
use App\Support\AppVersion;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * API de l'extension Chrome (0.8.0, routes/api.php, préfixe /api/extension) : chronos ouverts, démarrer, mettre en
 * pause, reprendre, arrêter ; recherche de tâches ouvertes et de clients. Clés de réponse en français, comme le
 * connecteur Claude. Toute écriture renvoie la liste à jour des chronos ouverts.
 */
class ExtensionController
{
    public function __construct(private TimeTracker $tracker) {}

    public function index(): JsonResponse
    {
        return $this->chronos();
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tache_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')],
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id'), 'required_without:tache_id'],
        ], ['client_id.required_without' => 'Choisir une tâche ou un client.']);

        $task = isset($data['tache_id']) ? Task::query()->with('client')->find($data['tache_id']) : null;
        $client = $task ? null : Client::query()->find($data['client_id']);
        $entry = $this->tracker->start($task, $client);

        return $this->chronos(($entry->wasRecentlyCreated ? 'Chrono démarré : ' : 'Chrono repris : ').$entry->label(), 201);
    }

    public function pause(int $chrono): JsonResponse
    {
        $entry = $this->tracker->pause($this->find($chrono));

        return $this->chronos('En pause : '.$entry->label());
    }

    public function resume(int $chrono): JsonResponse
    {
        $entry = $this->tracker->resume($this->find($chrono));

        return $this->chronos('Repris : '.$entry->label());
    }

    public function stop(Request $request, int $chrono): JsonResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'fin' => ['nullable', 'date', 'before_or_equal:now'],
        ], ['fin.before_or_equal' => 'L\'heure de fin ne peut pas être dans le futur.']);

        $entry = $this->find($chrono);
        try {
            $this->tracker->stop($entry, isset($data['fin']) ? CarbonImmutable::parse($data['fin']) : null, $data['note'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['fin' => [$e->getMessage()]]], 422);
        }

        return $this->chronos('Arrêté : '.Duration::format($entry->minutes).', '.$entry->label());
    }

    /** Tâches ouvertes : recherche dans le nom (et le client), ou celles d'un client ; les plus récentes d'abord. */
    public function tasks(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $clientId = $request->integer('client_id') ?: null;

        $tasks = Task::query()->open()->with('client')
            ->when($clientId, fn ($query) => $query->where('client_id', $clientId))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', '%'.$q.'%'))))
            ->orderByDesc('updated_at')->limit(40)->get();

        return response()->json(['taches' => $tasks->map(fn (Task $t) => [
            'id' => $t->id,
            'nom' => $t->name,
            'client' => $t->client ? ['id' => $t->client->id, 'nom' => $t->client->name] : null,
            'echeance' => $t->due_on?->format('d/m/Y'),
        ])->values()]);
    }

    /** Clients (internes d'abord), avec le nombre de tâches ouvertes. */
    public function clients(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $clients = Client::query()->ordered()
            ->withCount(['tasks as ouvertes' => fn ($query) => $query->open()])
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.$q.'%'))
            ->limit(300)->get();

        return response()->json(['clients' => $clients->map(fn (Client $c) => [
            'id' => $c->id, 'nom' => $c->name, 'interne' => (bool) $c->is_internal, 'taches_ouvertes' => (int) $c->ouvertes,
        ])->values()]);
    }

    private function find(int $id): TimeEntry
    {
        return TimeEntry::query()->running()->with(['task', 'client'])->findOr($id, fn () => abort(404, 'Ce chrono n\'est plus ouvert.'));
    }

    private function chronos(?string $message = null, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'chronos' => $this->tracker->open()->map(fn (TimeEntry $e) => [
                'id' => $e->id,
                'tache' => $e->task ? ['id' => $e->task->id, 'nom' => $e->task->name] : null,
                'client' => $e->client ? ['id' => $e->client->id, 'nom' => $e->client->name] : null,
                'libelle' => Str::limit($e->task?->name ?? $e->client?->name ?? 'Chrono', 80),
                'en_pause' => $e->isPaused(),
                'secondes' => $e->activeSeconds(),
                'debut' => $e->started_at->toIso8601String(),
                'oublie' => $e->isForgotten(),
                'facturable' => (bool) $e->billable,
            ])->values(),
            'gap' => ['version' => AppVersion::number(), 'url' => url('/')],
        ], $status);
    }
}
