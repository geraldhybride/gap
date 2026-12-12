{{-- Thème de GAP (copie de celui du Labo de Hybride Manager) : feuille public/css/gap/theme.css, versionnée par sa date pour passer les caches. --}}
<link rel="stylesheet" href="{{ asset('css/gap/theme.css') }}?v={{ @filemtime(public_path('css/gap/theme.css')) }}">
{{-- Tableaux plus larges que l'écran : classe lb-ta-wide (voir theme.css), revue à chaque changement de la page (Livewire peut retirer la classe en redessinant le tableau). --}}
<script>
    (() => {
        let queued = false;
        const scan = () => {
            queued = false;
            document.querySelectorAll('.fi-ta-content-ctn').forEach((box) => {
                const table = box.querySelector('.fi-ta-table');
                box.classList.toggle('lb-ta-wide', !! table && table.offsetWidth > box.clientWidth + 1);
            });
        };
        const queue = () => { if (! queued) { queued = true; requestAnimationFrame(scan); } };
        document.addEventListener('DOMContentLoaded', () => {
            scan();
            new MutationObserver(queue).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
        });
        window.addEventListener('resize', queue);
        document.addEventListener('livewire:navigated', queue);
    })();
</script>
