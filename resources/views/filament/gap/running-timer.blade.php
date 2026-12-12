{{-- Barre du haut : chrono en cours (Livewire) et styles du chrono. --}}
@auth
    <style>
        .gt-timer-wrap { display: flex; align-items: center; }
        .gt-timer { display: inline-flex; align-items: center; gap: .5rem; padding: .3rem .4rem .3rem .75rem; border-radius: 999px; background: var(--primary-50); color: var(--primary-800); font-size: .85rem; margin-right: .5rem; }
        html.dark .gt-timer { background: color-mix(in oklab, var(--primary-500) 20%, transparent); color: var(--primary-200); }
        .gt-timer-dot { width: .5rem; height: .5rem; border-radius: 999px; background: var(--primary-600); animation: gt-pulse 1.6s ease-in-out infinite; }
        .gt-timer-name { max-width: 14rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gt-timer-time { font-variant-numeric: tabular-nums; font-weight: 600; }
        .gt-timer-stop { border: 0; background: none; cursor: pointer; color: inherit; display: inline-flex; padding: .15rem; border-radius: 999px; }
        .gt-timer-stop:hover { background: color-mix(in oklab, currentColor 12%, transparent); }
        .gt-timer-stop svg { width: 1.1rem; height: 1.1rem; }
        .gt-timer-forgotten { background: var(--danger-50); color: var(--danger-700); }
        .gt-timer-forgotten .gt-timer-dot { background: var(--danger-600); }
        @keyframes gt-pulse { 50% { opacity: .35; } }
        @media (max-width: 640px) { .gt-timer-name { display: none; } }
        @media (prefers-reduced-motion: reduce) { .gt-timer-dot { animation: none; } }
    </style>
    @livewire(\App\Livewire\RunningTimer::class, key('gap-running-timer'))
@endauth
