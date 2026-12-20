{{-- Enregistrement automatique d'une note (0.9.0, EditClientNote) : 1,5 s après la dernière modification du formulaire,
     appel de autosave(). La comparaison avec le dernier envoi évite de boucler sur les réponses du serveur.

     Protection de l'éditeur : quand la structure du texte a changé (paragraphe ajouté…), Livewire remplace tout le
     formulaire à la réponse, et l'éditeur de Filament se recharge avec le texte ENVOYÉ, effaçant ce qui a été tapé
     pendant l'aller-retour (et déplaçant le curseur). Avant chaque réponse, l'éditeur est donc prévenu d'ignorer ce
     changement (« shouldUpdateState ») ; juste après, son contenu réel redevient l'état du formulaire, ce qui relance
     l'enregistrement s'il diffère. --}}
<div hidden
    x-data="{
        timer: null,
        last: null,
        snap() { return JSON.stringify($wire.data) },
        async run() {
            if (this.snap() === this.last) return
            this.last = this.snap()
            await $wire.autosave()
            this.last = this.snap()
        },
        editorData() {
            const root = document.querySelector('[x-data^=richEditorFormComponent]')
            return root ? Alpine.$data(root) : null
        },
        editor() {
            return document.querySelector('.gn-page-editor .tiptap')?.editor ?? null
        },
    }"
    x-init="
        last = snap()
        $wire.$watch('data', () => {
            if (snap() === last) return
            clearTimeout(timer)
            timer = setTimeout(() => run(), 1500)
        })
        window.addEventListener('beforeunload', () => { if (snap() !== last) run() })

        Livewire.hook('commit', ({ component, respond, succeed }) => {
            if (component.id !== $wire.$id) return
            respond(() => {
                const data = editorData()
                if (data && editor()) data.shouldUpdateState = false
            })
            succeed(() => setTimeout(() => {
                const data = editorData()
                const ed = editor()
                if (!data || !ed) return
                const current = ed.getJSON()
                if (JSON.stringify(current) !== JSON.stringify(data.state)) {
                    data.shouldUpdateState = false
                    data.state = current
                } else {
                    data.shouldUpdateState = true
                }
            }))
        })
    "
></div>
