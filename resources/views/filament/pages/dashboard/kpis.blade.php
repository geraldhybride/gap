<div class="gd-kpis">
    <a class="gd-kpi" href="{{ $timeUrl }}"><div class="gd-kpi-value">{{ \App\Support\Duration::format($today['minutes'], '0 min') }}</div><div class="gd-kpi-label">Temps passé aujourd'hui</div></a>
    <a class="gd-kpi" href="{{ $timeUrl }}"><div class="gd-kpi-value">{{ \App\Support\Duration::format($week['minutes'], '0 min') }}</div><div class="gd-kpi-label">Cette semaine{{ $week['share'] !== null ? ', '.round($week['share'] * 100).' % facturable' : '' }}</div></a>
    <a class="gd-kpi" href="{{ $todayUrl }}"><div class="gd-kpi-value">{{ $dueToday }}</div><div class="gd-kpi-label">Tâches pour aujourd'hui</div></a>
    <a class="gd-kpi" href="{{ $lateUrl }}"><div class="gd-kpi-value" @if ($late) style="color: var(--danger-600)" @endif>{{ $late }}</div><div class="gd-kpi-label">Tâches en retard</div></a>
    <a class="gd-kpi" href="{{ $inboxUrl }}"><div class="gd-kpi-value">{{ $inboxCount }}</div><div class="gd-kpi-label">Dans l'Inbox, à trier</div></a>
</div>
