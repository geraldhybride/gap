<x-filament-panels::page.simple>
    {{-- Le thème Filament n'est pas recompilé : styles locaux appuyés sur ses variables CSS. --}}
    <style>
        .gl-message { border-radius: .5rem; padding: .75rem 1rem; font-size: .875rem; line-height: 1.45; border: 1px solid; }
        .gl-info { background: var(--primary-50); border-color: var(--primary-200); color: var(--primary-800); }
        .gl-warning { background: var(--warning-50); border-color: var(--warning-200); color: var(--warning-800); }
        .gl-danger { background: var(--danger-50); border-color: var(--danger-200); color: var(--danger-800); }
        .dark .gl-message { background: transparent; }
        .dark .gl-info { color: var(--primary-300); border-color: var(--primary-700); }
        .dark .gl-warning { color: var(--warning-300); border-color: var(--warning-700); }
        .dark .gl-danger { color: var(--danger-300); border-color: var(--danger-700); }
        .gl-button { display: flex; align-items: center; justify-content: center; gap: .75rem; width: 100%; padding: .625rem 1rem;
            border-radius: .5rem; border: 1px solid var(--gray-300); background: #fff; color: var(--gray-800);
            font-size: .875rem; font-weight: 600; text-decoration: none; transition: background-color .15s, border-color .15s; }
        .gl-button:hover { background: var(--gray-50); border-color: var(--gray-400); }
        .gl-button:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }
        .dark .gl-button { background: var(--gray-900); border-color: var(--gray-700); color: var(--gray-100); }
        .dark .gl-button:hover { background: var(--gray-800); }
        .gl-note { font-size: .75rem; color: var(--gray-500); text-align: center; }
    </style>

    <div style="display: grid; gap: 1.25rem;">
        @if ($message)
            <div role="status" class="gl-message gl-{{ in_array($message['level'] ?? '', ['info', 'warning', 'danger'], true) ? $message['level'] : 'info' }}">
                {{ $message['text'] ?? '' }}
            </div>
        @endif

        <a href="{{ $googleUrl }}" class="gl-button">
            <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
                <path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.6-.4-3.9z"/>
                <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>
                <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/>
                <path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/>
            </svg>
            Se connecter avec Google
        </a>

        <p class="gl-note">Réservé à un seul compte Google.</p>
    </div>
</x-filament-panels::page.simple>
