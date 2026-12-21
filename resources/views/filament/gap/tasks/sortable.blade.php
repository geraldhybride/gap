{{-- Glisser-déposer des cartes avec choix de la place (0.10.2 Kanban, 0.10.3 Semaine). x-data="gapSortable()" sur le
     conteneur ; chaque colonne : x-on:dragover.prevent="place($event, $el, valeur)" et x-on:drop.prevent="drop($event,
     $el, valeur, 'méthode', 'méthode de copie')". La carte se place avant celle dont elle couvre la moitié haute (trait
     d'insertion, carte incluse avec 'sortable'), sinon en fin de colonne. La méthode Livewire reçoit (id, valeur, ordre) :
     ordre = identifiants de la colonne, carte déposée comprise ; avec Ctrl ou Alt et une méthode de copie, l'original
     garde sa place et 0 marque celle de la copie. --}}
<script>
    window.gapSortable ??= () => ({
        dragging: null, over: null, before: null, copying: false,
        cards(col) {
            return [...col.querySelectorAll('[data-task]')].map((c) => [Number(c.dataset.task), c])
                .filter(([id]) => this.copying || id !== this.dragging);
        },
        place(e, col, value, canCopy = false) {
            this.copying = canCopy && (e.ctrlKey || e.altKey);
            e.dataTransfer.dropEffect = this.copying ? 'copy' : 'move';
            this.over = value;
            const next = this.cards(col).find(([, c]) => { const r = c.getBoundingClientRect(); return e.clientY < r.top + r.height / 2; });
            this.before = next ? next[0] : 0;
        },
        drop(e, col, value, method, copyMethod = null) {
            const id = this.dragging || parseInt(e.dataTransfer.getData('text/plain'));
            if (id) {
                this.place(e, col, value, !! copyMethod);
                const ids = this.cards(col).map(([i]) => i);
                const at = this.before ? ids.indexOf(this.before) : -1;
                ids.splice(at < 0 ? ids.length : at, 0, this.copying ? 0 : id);
                this.$wire[this.copying ? copyMethod : method](id, value, ids);
            }
            this.dragging = null; this.over = null; this.before = null; this.copying = false;
        },
        reset() { this.over = null; this.before = null; },
    });
</script>
