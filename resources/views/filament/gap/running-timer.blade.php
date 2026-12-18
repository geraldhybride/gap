{{-- Barre du haut : chronos ouverts (Livewire) et leurs styles. --}}
@auth
    <style>
        .gt-timer-wrap { display: flex; align-items: center; position: relative; }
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
        .gt-timer-paused .gt-timer-dot { background: var(--gray-400); animation: none; }
        .gt-timer.gt-timer-paused { background: var(--gray-100); color: var(--gray-700); }
        html.dark .gt-timer.gt-timer-paused { background: color-mix(in oklab, var(--gray-500) 20%, transparent); color: var(--gray-200); }
        .gt-timer-more { border: 0; cursor: pointer; font: inherit; font-size: .75rem; font-weight: 700; padding: .1rem .45rem; border-radius: 999px; background: color-mix(in oklab, currentColor 14%, transparent); color: inherit; }
        .gt-timer-panel { position: absolute; top: calc(100% + .4rem); right: .5rem; z-index: 40; width: min(24rem, 92vw); padding: .4rem; border-radius: .9rem; background: #fff; box-shadow: 0 10px 30px rgb(0 0 0 / .14), 0 0 0 1px rgb(0 0 0 / .06); }
        html.dark .gt-timer-panel { background: var(--gray-900); box-shadow: 0 10px 30px rgb(0 0 0 / .5), 0 0 0 1px rgb(255 255 255 / .08); }
        .gt-timer-panel-head { font-size: .75rem; font-weight: 600; color: var(--gray-500); padding: .35rem .6rem .45rem; }
        .gt-timer-row { display: flex; align-items: center; gap: .5rem; padding: .45rem .4rem .45rem .6rem; border-radius: .6rem; font-size: .85rem; }
        .gt-timer-row:hover { background: var(--gray-50); }
        html.dark .gt-timer-row:hover { background: color-mix(in oklab, var(--gray-500) 12%, transparent); }
        .gt-timer-row .gt-timer-dot { flex: none; }
        .gt-timer-row.gt-timer-forgotten { color: var(--danger-700); }
        .gt-timer-row-name { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .gt-timer-row-name span, .gt-timer-row-name small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gt-timer-row-name small { color: var(--gray-500); font-size: .72rem; }
        @keyframes gt-pulse { 50% { opacity: .35; } }
        @media (max-width: 640px) { .gt-timer-name { display: none; } }
        @media (prefers-reduced-motion: reduce) { .gt-timer-dot { animation: none; } }
    </style>
    @livewire(\App\Livewire\RunningTimer::class, key('gap-running-timer'))
@endauth
