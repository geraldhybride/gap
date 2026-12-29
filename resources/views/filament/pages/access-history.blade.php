{{-- Tout ce qu'on sait d'une adresse IP (0.19.0, App\Services\Security\AccessHistory). Styles .lb-timeline* et .gx-* de theme.css. --}}
@php
    use App\Models\AccessDetail;
    use App\Models\AccessEvent;
    use App\Services\Security\GeoIp;
    use App\Support\UserAgent;

    $tz = config('app.timezone');
    $number = fn (int $value) => number_format($value, 0, ',', ' ');
    $facts = array_filter([
        'Pays' => $country ? GeoIp::name($country) : null,
        'Lieu (approximatif)' => $place,
        'Opérateur' => $network['name'] ? $network['name'].($network['asn'] ? ' (AS'.$network['asn'].')' : '') : null,
        'Nom de machine' => $hostname,
        'Première fois' => $first?->timezone($tz)->format('d/m/Y à H:i'),
        'Dernière fois' => $last?->timezone($tz)->format('d/m/Y à H:i'),
        'Tentatives' => $number($attempts).', dont refusées : '.$number($refused),
    ]);
    $headers = ['accept' => 'Contenus acceptés', 'accept-encoding' => 'Compressions acceptées', 'content-type' => 'Type du contenu envoyé', 'content-length' => 'Taille envoyée (octets)',
        'origin' => 'Site d\'origine', 'x-requested-with' => 'Demandé par', 'x-forwarded-for' => 'Adresse déclarée par un relais', 'x-real-ip' => 'Adresse réelle déclarée', 'via' => 'Relais', 'forwarded' => 'Relais (détail)',
        'from' => 'Contact déclaré', 'dnt' => 'Ne pas suivre', 'sec-gpc' => 'Refus du partage de données', 'sec-ch-ua' => 'Navigateur (détail)', 'sec-ch-ua-platform' => 'Système déclaré', 'sec-ch-ua-mobile' => 'Mobile déclaré',
        'sec-fetch-site' => 'Provenance de la demande', 'sec-fetch-mode' => 'Mode de la demande', 'sec-fetch-dest' => 'But de la demande', 'purpose' => 'Raison'];
@endphp

<div class="lb-timeline">
    <dl class="gx-facts">
        @foreach ($facts as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>

    @foreach ($rows->groupBy(fn ($row) => $row->created_at->timezone($tz)->toDateString()) as $day => $items)
        <section wire:key="gx-{{ $day }}">
            <h3 class="lb-timeline-day">{{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::parse($day)->locale('fr')->translatedFormat('l j F Y')) }}</h3>
            @foreach ($items as $row)
                @php
                    $detailed = $row instanceof AccessDetail;
                    [$label, $color] = AccessEvent::TYPES[$row->type] ?? [$row->type, 'gray'];
                    $agent = UserAgent::parse($row->user_agent);
                    $technical = $detailed ? ($row->technical ?? []) : [];
                    $info = array_filter([
                        'Compte' => $row->email,
                        'Demande' => $detailed ? trim($row->method.' '.($technical['scheme'] ?? '').'://'.$row->host.$row->path) : $row->path,
                        'Paramètres' => $row->query,
                        'Champs envoyés' => implode(', ', $technical['fields'] ?? []),
                        'Venait de' => $row->referer,
                        'Robot ou outil' => $agent['bot'],
                        'Navigateur' => $agent['browser'],
                        'Système' => $agent['system'],
                        'Appareil' => $agent['device'],
                        'Langues' => $row->language,
                        'Identité déclarée' => $row->user_agent,
                        'Lieu ce jour-là' => implode(', ', array_filter([$row->city, $row->region, $row->country ? GeoIp::name($row->country) : null])),
                        'Opérateur ce jour-là' => $row->operator ? $row->operator.' (AS'.$row->asn.')' : null,
                        'Protocole' => $technical['protocol'] ?? null,
                        'Port du visiteur' => $technical['port'] ?? null,
                        ...collect($technical['headers'] ?? [])->mapWithKeys(fn ($value, $name) => [$headers[$name] ?? $name => $value])->all(),
                    ], fn ($value) => filled($value));
                @endphp
                <details class="gx-attempt" wire:key="gx-{{ $detailed ? 'd' : 'e' }}{{ $row->id }}">
                    <summary>
                        <time datetime="{{ $row->created_at->toIso8601String() }}">{{ $row->created_at->timezone($tz)->format('H:i:s') }}</time>
                        <span><x-filament::badge :color="$color">{{ $label }}</x-filament::badge></span>
                        <span class="lb-timeline-detail">{{ $row->method && $row->method !== 'GET' ? $row->method.' ' : '' }}{{ $row->path }}@if (! $detailed && $row->hits > 1) <strong>({{ $number($row->hits) }} tentatives dans l'heure)</strong>@endif</span>
                        <span class="lb-muted">{{ UserAgent::label($row->user_agent) }}</span>
                    </summary>
                    <dl class="gx-info">
                        @foreach ($info as $name => $value)
                            <dt>{{ $name }}</dt><dd>{{ $value }}</dd>
                        @endforeach
                    </dl>
                </details>
            @endforeach
        </section>
    @endforeach

    @if ($more)
        <p class="lb-muted">Seules les {{ \App\Services\Security\AccessHistory::LIMIT }} lignes les plus récentes sont affichées.</p>
    @endif
    @if ($undetailed > 0)
        <p class="lb-muted">{{ $number($undetailed) }} {{ $undetailed > 1 ? 'tentatives comptées' : 'tentative comptée' }} sans détail : avant la version 0.19.0, ou au-delà de {{ AccessDetail::DAILY_LIMIT }} par jour.</p>
    @endif
    <p class="lb-muted">Navigateur, système et langues sont déclarés par le visiteur : un robot peut mentir. {{ GeoIp::ATTRIBUTION }}.</p>
</div>
