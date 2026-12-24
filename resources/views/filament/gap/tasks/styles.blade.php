{{-- Styles des vues de tâches (kanban, semaine, terminées), appuyés sur les variables du thème. --}}
<style>
    .gt-toolbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
    .gt-switch { display: inline-flex; padding: .2rem; border-radius: 999px; background: var(--lb-card, #fff); box-shadow: var(--lb-shadow); }
    .gt-switch button, .gt-switch a { border: 0; background: none; cursor: pointer; font: inherit; font-size: .85rem; padding: .35rem .85rem; border-radius: 999px; color: var(--lb-ink); text-decoration: none; }
    .gt-switch .gt-switch-on { background: var(--primary-600); color: #fff; }
    .gt-select { font: inherit; font-size: .85rem; padding: .4rem 2rem .4rem .8rem; border-radius: 999px; border: 1px solid var(--lb-line); background-color: var(--lb-card, #fff); color: var(--lb-ink); }
    .gt-board { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(16rem, 1fr); gap: 1rem; overflow-x: auto; padding-bottom: .5rem; align-items: start; }
    .gt-col { background: color-mix(in oklab, var(--lb-card, #fff) 55%, transparent); border-radius: 1.25rem; padding: .75rem; min-height: 8rem; transition: box-shadow .12s; }
    .gt-col-over { box-shadow: inset 0 0 0 2px var(--primary-400); }
    .gt-col-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: .6rem; }
    .gt-count { font-size: .8rem; color: var(--lb-muted); font-variant-numeric: tabular-nums; }
    .gt-col-body { display: grid; grid-template-columns: minmax(0, 1fr); gap: .4rem; }
    .gt-empty { font-size: .8rem; color: var(--lb-muted); text-align: center; padding: 1rem 0; margin: 0; }
    .gt-card { position: relative; display: grid; grid-template-columns: minmax(0, 1fr); gap: .15rem; padding: .45rem .3rem .3rem .6rem; background: var(--lb-card, #fff); border-radius: .9rem; box-shadow: var(--lb-shadow); border-left: 3px solid transparent; }
    .gt-card[draggable="true"] { cursor: grab; }
    /* 0.12.4 : liseré bleu des tâches « En cours », avant les règles retard et chrono, qui restent prioritaires. */
    .gt-card-active { border-left-color: var(--info-500); }
    /* 0.16.3 : engagement du jour : liseré ambre ; retard et chrono restent prioritaires. */
    .gt-card-commit-today { border-left-color: var(--warning-500); }
    .gt-card-late { border-left-color: var(--danger-500); }
    .gt-card-done { background: color-mix(in srgb, var(--gray-500) 7%, var(--lb-card, #fff)); } /* 0.12.8 : gris discret au lieu du vert */
    /* 0.12.2 : tâche « En cours » : fond bleu léger (couleur de son badge d'état). */
    .gt-card-active { background: color-mix(in srgb, var(--info-500) 22%, var(--lb-card, #fff)); }
    /* 0.10.8 : tâche terminée sur 3 lignes : nom ; client + temps ; boutons. */
    .gt-card-done .gt-card-name { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gt-card-done .gt-card-due, .gt-card-done .gt-card-type, .gt-card-done .gt-card-cal, .gt-card-done .gt-card-order, .gt-card-done .gt-card-project { display: none; }
    /* 0.13.1 : projet, discret, coupé par « … ». */
    .gt-card-project { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-style: italic; }
    .gt-card-order { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .gt-card-done .gt-card-meta { flex-wrap: nowrap; white-space: nowrap; overflow: hidden; }
    .gt-card-done .gt-card-client, .gt-card-done .gt-card-tt { flex: 0 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
    .gt-card-done .gt-card-tools { flex-basis: 100%; justify-content: flex-end; }
    .gt-card-done .gt-card-name { text-decoration: line-through; color: var(--lb-muted); }
    /* 0.10.7 : cartes compactes. Le bouton du nom couvre toute la carte (clic n'importe où = fiche) ; pied = infos + boutons, sur une ligne quand la place suffit. */
    .gt-card-main { min-width: 0; text-align: left; border: 0; background: none; cursor: pointer; font: inherit; color: inherit; padding: 0 .3rem 0 0; }
    .gt-card-main::after { content: ""; position: absolute; inset: 0; border-radius: inherit; }
    .gt-card-main:focus-visible { outline: none; }
    .gt-card-main:focus-visible::after { box-shadow: inset 0 0 0 2px var(--primary-500); }
    .gt-card-name { display: block; font-size: .875rem; font-weight: 500; line-height: 1.25; overflow-wrap: anywhere; }
    .gt-card-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 0 .4rem; }
    .gt-card-meta { flex: 1 1 auto; min-width: 0; display: flex; flex-wrap: wrap; gap: .05rem .5rem; font-size: .75rem; line-height: 1.3; color: var(--lb-muted); align-items: center; }
    .gt-card-client { font-weight: 600; color: var(--gray-700); } /* 0.12.8 : gris foncé au lieu de framboise */
    html.dark .gt-card-client { color: var(--gray-300); }
    .gt-card-late .gt-card-due { color: var(--danger-600); font-weight: 600; }
    .gt-card-tools { position: relative; z-index: 1; display: flex; flex-wrap: wrap; justify-content: flex-end; max-width: 100%; margin-left: auto; }
    .gt-card-btn { border: 0; background: none; cursor: pointer; padding: .2rem; color: var(--lb-muted); border-radius: .5rem; display: inline-flex; }
    .gt-card-btn:hover { color: var(--primary-600); background: color-mix(in oklab, var(--primary-500) 10%, transparent); }
    .gt-card-done-btn:hover { color: var(--success-600); }
    .gt-card-delete-btn:hover { color: var(--danger-600); background: color-mix(in oklab, var(--danger-500) 10%, transparent); }
    /* 0.16.5 : pictos d'information (résumé, notes liées), en framboise pour les distinguer des actions. */
    .gt-card-info { color: var(--primary-600); align-items: center; }
    html.dark .gt-card-info { color: var(--primary-300); }
    .gt-card-info-count { font-size: .68rem; font-weight: 700; line-height: 1; margin-left: .1rem; }
    .gt-card-timer .gt-card-btn { padding-inline: .1rem; } /* chrono ouvert : jusqu'à 8 boutons, sur une seule ligne */
    .gt-card-btn svg { width: .9rem; height: .9rem; }
    .gt-card-tt { font-variant-numeric: tabular-nums; }
    /* Chrono ouvert sur la tâche (0.10.2) : bord et pastille qui pulse (en marche), orange en pause. */
    .gt-card-timer { border-left-color: var(--success-500); box-shadow: var(--lb-shadow), 0 0 0 1px color-mix(in oklab, var(--success-500) 35%, transparent); }
    .gt-card-timer-paused { border-left-color: var(--warning-500); box-shadow: var(--lb-shadow), 0 0 0 1px color-mix(in oklab, var(--warning-500) 35%, transparent); }
    .gt-card-chrono { display: inline-flex; align-items: center; gap: .3rem; padding: 0 .45rem; border-radius: 999px; font-weight: 600; font-variant-numeric: tabular-nums;
        color: var(--success-700); background: color-mix(in oklab, var(--success-500) 14%, transparent); }
    .gt-card-timer-paused .gt-card-chrono { color: var(--warning-700); background: color-mix(in oklab, var(--warning-500) 16%, transparent); }
    html.dark .gt-card-chrono { color: var(--success-300); }
    html.dark .gt-card-timer-paused .gt-card-chrono { color: var(--warning-300); }
    .gt-card-chrono-dot { width: .45rem; height: .45rem; border-radius: 50%; background: currentColor; animation: gt-pulse 1.6s ease-in-out infinite; }
    .gt-card-timer-paused .gt-card-chrono-dot { animation: none; }
    @keyframes gt-pulse { 50% { opacity: .25; } }
    @media (prefers-reduced-motion: reduce) { .gt-card-chrono-dot { animation: none; } }
    .gt-card-timer-btn { color: var(--success-600); }
    .gt-card-timer-paused .gt-card-timer-btn { color: var(--warning-600); }
    /* Kanban (0.10.2) : trait d'insertion pendant un glisser-déposer dans une colonne. */
    .gt-card-drop-before::before, .gt-col-drop-end > .gt-col-body::after { content: ""; display: block; height: 3px; border-radius: 3px; background: var(--primary-500); }
    .gt-card-drop-before::before { position: absolute; left: .25rem; right: .25rem; top: -.4rem; }
    .gt-card-tt-over { color: var(--danger-600); font-weight: 600; }
    .gt-day-time { display: flex; flex-wrap: wrap; gap: .2rem .6rem; font-size: .75rem; color: var(--lb-muted); margin: -.35rem 0 .6rem; font-variant-numeric: tabular-nums; }
    .gt-day-time strong { color: var(--lb-ink); font-weight: 600; }
    .gt-card-cal { display: inline-flex; align-items: center; gap: .2rem; color: var(--primary-600); }
    .gt-card-cal svg { width: .85rem; height: .85rem; }
    .gt-card-cal-wait { color: var(--warning-600); }
    .gt-event { display: grid; gap: .1rem; padding: .45rem .65rem; border-radius: .75rem; border-left: 3px solid var(--primary-600);
        background: color-mix(in oklch, var(--primary-500) 8%, transparent); color: inherit; text-decoration: none; font-size: .8rem; }
    /* 0.10.8 : rendez-vous sur une ligne, heure puis nom coupé par « … » ; le lieu passe dans l'infobulle. */
    .gt-days .gt-event { display: flex; gap: .4rem; align-items: baseline; min-width: 0; white-space: nowrap; }
    .gt-days .gt-event-time { flex: none; }
    .gt-days .gt-event-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
    .gt-event:hover { background: color-mix(in oklch, var(--primary-500) 14%, transparent); }
    .gt-event-time { font-weight: 600; color: var(--primary-700); font-variant-numeric: tabular-nums; }
    .dark .gt-event-time { color: var(--primary-300); }
    .gt-event-place { color: var(--gray-500); }
    .gt-days { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); align-items: start; }
    .gt-week { display: grid; gap: 1rem; grid-template-columns: 16rem minmax(0, 1fr); align-items: start; }
    .gt-week-main { display: grid; gap: 1rem; min-width: 0; }
    .gt-week .gt-days { grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); }
    @media (min-width: 1100px) { .gt-week .gt-days-week { grid-template-columns: repeat(var(--gt-day-count, 5), minmax(0, 1fr)); } }
    .gt-week-plan { position: sticky; top: 1rem; max-height: calc(100vh - 2rem); overflow-y: auto; }
    .gt-week-range { display: inline-flex; align-items: baseline; gap: .6rem; font-weight: 600; font-size: 1rem; }
    .gt-week-num { font-size: .8rem; font-weight: 500; color: var(--lb-muted); }
    .gt-hint { font-size: .75rem; color: var(--lb-muted); margin: -.3rem 0 .6rem; }
    @media (max-width: 900px) { .gt-week { grid-template-columns: 1fr; } .gt-week-plan { position: static; max-height: none; } }
    .gt-day-today { box-shadow: inset 0 0 0 2px var(--primary-500); }
    .gt-day-head { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: .6rem; }
    .gt-day-name { font-weight: 600; text-transform: capitalize; }
    /* Téléphone (0.7.0) : jours plus compacts, un jour vide ne prend presque pas de place. */
    @media (max-width: 640px) { .gt-days { gap: .6rem; } .gt-days .gt-col { min-height: 0; padding: .6rem .75rem; } .gt-days .gt-day-head { margin-bottom: .3rem; } .gt-days .gt-empty { display: none; } .gt-days .gt-col-body:empty { display: none; } }
    .gt-list { display: grid; gap: 1.25rem; }
    .gt-list h3 { font-size: .95rem; font-weight: 600; margin: 0 0 .5rem; text-transform: capitalize; }
    .gt-list-items { display: grid; gap: .5rem; grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr)); }
    .gt-lead { font-size: .75rem; color: var(--lb-muted); }
    /* 0.12.8 : lisibilité de la Semaine. */
    /* Boutons des cartes au survol seulement (souris) ; toujours visibles au toucher et sur une carte dont le chrono est ouvert. */
    @media (hover: hover) {
        .gt-card:not(.gt-card-timer) .gt-card-tools { position: absolute; right: .3rem; bottom: .25rem; max-width: calc(100% - .6rem); padding: .05rem .1rem; border-radius: .6rem;
            background: var(--lb-card, #fff); box-shadow: var(--lb-shadow); opacity: 0; pointer-events: none; transition: opacity .12s; }
        .gt-card:not(.gt-card-timer):hover .gt-card-tools, .gt-card:not(.gt-card-timer):focus-within .gt-card-tools { opacity: 1; pointer-events: auto; }
        html.dark .gt-card:not(.gt-card-timer) .gt-card-tools { background: var(--gray-800); }
    }
    .gt-help { display: inline-flex; vertical-align: middle; color: var(--lb-muted); cursor: help; }
    .gt-help svg { width: .95rem; height: .95rem; }
    .gt-day-holiday { margin-left: .3rem; padding: 0 .4rem; border-radius: 999px; font-size: .7rem; font-weight: 600; background: var(--gray-200); color: var(--gray-700); vertical-align: middle; }
    html.dark .gt-day-holiday { background: var(--gray-700); color: var(--gray-200); }
    .gt-day-load { display: flex; align-items: center; gap: .45rem; margin: -.3rem 0 .6rem; font-size: .72rem; color: var(--lb-muted); font-variant-numeric: tabular-nums; }
    .gt-day-load-bar { flex: 1 1 auto; height: .35rem; border-radius: 999px; background: var(--gray-200); overflow: hidden; }
    html.dark .gt-day-load-bar { background: var(--gray-700); }
    .gt-day-load-bar span { display: block; height: 100%; border-radius: inherit; background: var(--gray-500); }
    .gt-day-load.is-over .gt-day-load-bar span { background: var(--danger-600); }
    .gt-day-load.is-over .gt-day-load-text { color: var(--danger-600); font-weight: 700; }
    .gt-day-load-text { flex: none; white-space: nowrap; }
    .gt-day-promised { margin: -.2rem 0 .6rem; font-size: .75rem; }
    .gt-day-promised summary { display: inline-flex; align-items: center; gap: .25rem; padding: .1rem .5rem; border-radius: 999px; cursor: pointer; list-style: none;
        background: var(--gray-900); color: #fff; font-weight: 600; }
    .gt-day-promised summary::-webkit-details-marker { display: none; }
    .gt-day-promised.is-alert summary { background: var(--danger-600); }
    html.dark .gt-day-promised summary { background: var(--gray-100); color: var(--gray-900); }
    html.dark .gt-day-promised.is-alert summary { background: var(--danger-600); color: #fff; }
    .gt-day-promised.is-today summary, html.dark .gt-day-promised.is-today summary { background: var(--warning-400); color: var(--gray-950); font-weight: 700; } /* 0.16.3 */
    .gt-day-promised svg { width: .8rem; height: .8rem; }
    .gt-day-promised ul { margin: .35rem 0 0; padding: .4rem .6rem; border-radius: .6rem; background: var(--lb-card, #fff); box-shadow: var(--lb-shadow); display: grid; gap: .2rem; line-height: 1.3; }
    .gt-day-promised li { font-weight: 600; }
    .gt-day-promised-client { color: var(--lb-muted); font-weight: 400; }
    .gt-done-fold { margin-top: .2rem; }
    .gt-done-fold > summary { display: flex; align-items: center; gap: .3rem; padding: .35rem .6rem; border-radius: .9rem; cursor: pointer; list-style: none;
        font-size: .78rem; color: var(--lb-muted); background: color-mix(in oklab, var(--gray-500) 8%, transparent); }
    .gt-done-fold > summary::-webkit-details-marker { display: none; }
    .gt-done-fold > summary:hover { color: var(--lb-ink); }
    .gt-done-fold > summary svg { width: .85rem; height: .85rem; }
    .gt-done-fold[open] > summary { margin-bottom: .4rem; }
</style>
