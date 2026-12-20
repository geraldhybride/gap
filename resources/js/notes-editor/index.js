/*
 * Extension de l'éditeur des notes de GAP (0.9.0), chargée par Filament (RichEditor → NoteEditorPlugin).
 * Gestes proches de Notion :
 *  - menu « / » pour insérer un bloc (titres, listes, cases à cocher, tableau, dépliant, colonnes…) ;
 *  - listes de cases à cocher (TaskList / TaskItem de TipTap, absentes de l'éditeur de Filament) ;
 *  - poignée « ⋮⋮ » à gauche du bloc survolé : glisser pour le déplacer entre deux blocs, cliquer pour le sélectionner ;
 *  - barre de mise en forme au-dessus du texte sélectionné.
 * Aucun import de ProseMirror : tout passe par les commandes de l'éditeur, pour ne pas mélanger deux copies de la
 * bibliothèque (celle de Filament et celle de ce fichier).
 * Compilation : npm run build (fichier produit : public/js/gap/notes-editor.js, versionné).
 */
import { Extension } from '@tiptap/core'
import { TaskItem, TaskList } from '@tiptap/extension-list'

const fold = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

/** Blocs du menu « / ». « need » : commande requise (le bloc est caché si l'éditeur ne la connaît pas). */
const BLOCKS = [
    { label: 'Texte', hint: 'Paragraphe simple', icon: 'T', keys: 'paragraphe texte', need: 'setParagraph', run: (c) => c.setParagraph() },
    { label: 'Titre 1', hint: 'Grand titre', icon: 'H1', keys: 'titre h1 heading', need: 'setHeading', run: (c) => c.setHeading({ level: 1 }) },
    { label: 'Titre 2', hint: 'Titre de partie', icon: 'H2', keys: 'titre h2 heading', need: 'setHeading', run: (c) => c.setHeading({ level: 2 }) },
    { label: 'Titre 3', hint: 'Petit titre', icon: 'H3', keys: 'titre h3 heading', need: 'setHeading', run: (c) => c.setHeading({ level: 3 }) },
    { label: 'Liste à puces', hint: '« - » puis espace', icon: '•', keys: 'liste puces bullet', need: 'toggleBulletList', run: (c) => c.toggleBulletList() },
    { label: 'Liste numérotée', hint: '« 1. » puis espace', icon: '1.', keys: 'liste numerotee ordonnee', need: 'toggleOrderedList', run: (c) => c.toggleOrderedList() },
    { label: 'Liste de cases', hint: '« [] » puis espace', icon: '☑', keys: 'cases cocher taches todo checklist', need: 'toggleTaskList', run: (c) => c.toggleTaskList() },
    { label: 'Citation', hint: '« > » puis espace', icon: '❝', keys: 'citation quote', need: 'toggleBlockquote', run: (c) => c.toggleBlockquote() },
    { label: 'Code', hint: '« ``` » puis espace', icon: '</>', keys: 'code bloc', need: 'toggleCodeBlock', run: (c) => c.toggleCodeBlock() },
    { label: 'Tableau', hint: '3 colonnes avec en-tête', icon: '▦', keys: 'tableau table', need: 'insertTable', run: (c) => c.insertTable({ rows: 3, cols: 3, withHeaderRow: true }) },
    { label: 'Dépliant', hint: 'Bloc à ouvrir et fermer', icon: '▸', keys: 'depliant toggle details replier', need: 'setDetails', run: (c) => c.setDetails() },
    { label: 'Deux colonnes', hint: 'Côte à côte', icon: '◫', keys: 'colonnes deux grille', need: 'insertGrid', run: (c) => c.insertGrid({ columns: [1, 1], fromBreakpoint: 'md' }) },
    { label: 'Trois colonnes', hint: 'Côte à côte', icon: '▥', keys: 'colonnes trois grille', need: 'insertGrid', run: (c) => c.insertGrid({ columns: [1, 1, 1], fromBreakpoint: 'md' }) },
    { label: 'Séparateur', hint: '« --- »', icon: '—', keys: 'separateur ligne trait', need: 'setHorizontalRule', run: (c) => c.setHorizontalRule() },
]

/* ---------------------------------------------------------------- Menu « / » */

const SlashMenu = Extension.create({
    name: 'gapSlashMenu',
    priority: 1000,

    addStorage() {
        return { menu: null, open: false, from: 0, items: [], index: 0, dismissed: null }
    },

    onCreate() {
        const s = this.storage
        s.menu = document.createElement('div')
        s.menu.className = 'gn-slash'
        s.menu.setAttribute('role', 'listbox')
        s.menu.hidden = true
        document.body.appendChild(s.menu)
    },

    onDestroy() {
        this.storage.menu?.remove()
    },

    onUpdate() {
        slashCheck(this.editor, this.storage)
    },

    onSelectionUpdate() {
        const s = this.storage
        if (s.open && this.editor.state.selection.from < s.from + 1) slashClose(s)
    },

    onBlur() {
        setTimeout(() => slashClose(this.storage), 150)
    },

    addKeyboardShortcuts() {
        const s = this.storage
        const move = (step) => () => {
            if (!s.open) return false
            s.index = (s.index + step + s.items.length) % s.items.length
            slashRender(this.editor, s)
            return true
        }
        const choose = () => {
            if (!s.open) return false
            slashChoose(this.editor, s, s.items[s.index])
            return true
        }

        return {
            ArrowDown: move(1),
            ArrowUp: move(-1),
            Enter: choose,
            Tab: choose,
            Escape: () => {
                if (!s.open) return false
                s.dismissed = s.from
                slashClose(s)
                return true
            },
        }
    },
})

function slashCheck(editor, s) {
    const { selection } = editor.state
    const $from = selection.$from
    if (!selection.empty || !$from.parent.isTextblock || $from.parent.type.name === 'codeBlock') return slashClose(s)

    const before = $from.parent.textBetween(0, $from.parentOffset, undefined, '\ufffc')
    const match = before.match(/(?:^|\s)\/([\p{L}\d]*(?: [\p{L}\d]+){0,3})$/u)
    if (!match) {
        s.dismissed = null
        return slashClose(s)
    }

    const from = $from.pos - match[1].length - 1
    if (s.dismissed === from) return

    const query = fold(match[1])
    s.items = BLOCKS.filter((b) => typeof editor.commands[b.need] === 'function')
        .filter((b) => !query || fold(b.label + ' ' + b.keys).split(/\s+/).some((w) => w.startsWith(query)) || fold(b.label).includes(query))
    if (!s.items.length) return slashClose(s)

    if (!s.open || s.from !== from) s.index = 0
    s.index = Math.min(s.index, s.items.length - 1)
    s.from = from
    s.open = true
    slashRender(editor, s)
}

function slashRender(editor, s) {
    s.menu.innerHTML = ''
    const title = document.createElement('div')
    title.className = 'gn-slash-title'
    title.textContent = 'Blocs'
    s.menu.appendChild(title)

    s.items.forEach((item, i) => {
        const row = document.createElement('button')
        row.type = 'button'
        row.className = 'gn-slash-item' + (i === s.index ? ' is-active' : '')
        row.setAttribute('role', 'option')
        row.setAttribute('aria-selected', i === s.index ? 'true' : 'false')
        row.innerHTML = '<span class="gn-slash-icon"></span><span class="gn-slash-text"><span class="gn-slash-label"></span><span class="gn-slash-hint"></span></span>'
        row.querySelector('.gn-slash-icon').textContent = item.icon
        row.querySelector('.gn-slash-label').textContent = item.label
        row.querySelector('.gn-slash-hint').textContent = item.hint
        row.addEventListener('mousedown', (e) => e.preventDefault())
        row.addEventListener('click', () => slashChoose(editor, s, item))
        row.addEventListener('mouseenter', () => {
            s.index = i
            s.menu.querySelectorAll('.gn-slash-item').forEach((el, j) => el.classList.toggle('is-active', j === i))
        })
        s.menu.appendChild(row)
    })

    s.menu.hidden = false
    const coords = editor.view.coordsAtPos(s.from)
    const height = s.menu.offsetHeight
    const below = coords.bottom + 6 + height < window.innerHeight
    s.menu.style.left = Math.min(coords.left, window.innerWidth - s.menu.offsetWidth - 8) + 'px'
    s.menu.style.top = (below ? coords.bottom + 6 : Math.max(8, coords.top - height - 6)) + 'px'
    s.menu.querySelector('.is-active')?.scrollIntoView({ block: 'nearest' })
}

function slashChoose(editor, s, item) {
    if (!item) return
    const to = editor.state.selection.from
    const chain = editor.chain().focus().deleteRange({ from: s.from, to })
    slashClose(s)
    item.run(chain).run()
}

function slashClose(s) {
    s.open = false
    if (s.menu) s.menu.hidden = true
}

/* ---------------------------------------------------------------- Poignée de déplacement des blocs */

const DragHandle = Extension.create({
    name: 'gapDragHandle',

    addStorage() {
        return { handle: null, pos: null, dom: null, hideTimer: null, cleanup: null, dragging: false }
    },

    onCreate() {
        const editor = this.editor
        const s = this.storage
        const view = editor.view
        const host = view.dom.parentElement
        if (!host || !editor.isEditable) return
        host.classList.add('gn-drag-host')

        const handle = document.createElement('div')
        handle.className = 'gn-drag'
        handle.draggable = true
        handle.title = 'Glisser pour déplacer · cliquer pour sélectionner'
        handle.innerHTML = '<svg viewBox="0 0 10 16" width="10" height="16" aria-hidden="true"><circle cx="2" cy="2" r="1.5"/><circle cx="8" cy="2" r="1.5"/><circle cx="2" cy="8" r="1.5"/><circle cx="8" cy="8" r="1.5"/><circle cx="2" cy="14" r="1.5"/><circle cx="8" cy="14" r="1.5"/></svg>'
        handle.hidden = true
        host.appendChild(handle)
        s.handle = handle

        const show = (event) => {
            clearTimeout(s.hideTimer)
            const box = view.dom.getBoundingClientRect()
            const found = view.posAtCoords({ left: Math.max(box.left + 4, Math.min(event.clientX, box.right - 4)), top: event.clientY })
            if (!found) return
            // Bloc de premier niveau sous la souris : ancêtre de la position, ou nœud désigné par « inside ».
            const doc = view.state.doc
            const $pos = doc.resolve(found.pos)
            let start
            if ($pos.depth >= 1) {
                start = $pos.before(1)
            } else if (found.inside >= 0) {
                const $inside = doc.resolve(found.inside)
                start = $inside.depth >= 1 ? $inside.before(1) : found.inside
            } else {
                return
            }
            const node = doc.nodeAt(start)
            const dom = node ? view.nodeDOM(start) : null
            if (!(dom instanceof HTMLElement)) return

            s.pos = start
            s.dom = dom
            const hostBox = host.getBoundingClientRect()
            const blockBox = dom.getBoundingClientRect()
            const line = parseFloat(getComputedStyle(dom).lineHeight) || 24
            handle.style.top = blockBox.top - hostBox.top + Math.max(0, (Math.min(line, blockBox.height) - 22) / 2) + 'px'
            handle.style.left = Math.max(0, box.left - hostBox.left - 26) + 'px'
            handle.hidden = false
        }
        const hideSoon = () => {
            clearTimeout(s.hideTimer)
            s.hideTimer = setTimeout(() => (handle.hidden = true), 400)
        }

        // Dépôt entre deux blocs de premier niveau, comme dans Notion (et jamais dans une cellule de tableau) :
        // une ligne montre l'endroit, puis le bloc est déplacé par une transaction de l'éditeur.
        const line = document.createElement('div')
        line.className = 'gn-drop-line'
        line.hidden = true
        host.appendChild(line)

        const target = (event) => {
            const doc = view.state.doc
            const hostBox = host.getBoundingClientRect()
            let found = null
            doc.forEach((child, offset) => {
                if (found) return
                const dom = view.nodeDOM(offset)
                if (!(dom instanceof HTMLElement)) return
                const box = dom.getBoundingClientRect()
                if (event.clientY < box.top + box.height / 2) found = { pos: offset, y: box.top - hostBox.top }
            })
            if (!found) {
                const last = view.dom.lastElementChild?.getBoundingClientRect()
                found = { pos: doc.content.size, y: (last ? last.bottom : hostBox.top) - hostBox.top }
            }
            return found
        }

        const onDragStart = (event) => {
            if (s.pos === null || !s.dom) return
            s.dragging = true
            event.dataTransfer.effectAllowed = 'move'
            event.dataTransfer.clearData()
            event.dataTransfer.setData('text/plain', s.dom.textContent || '')
            event.dataTransfer.setDragImage(s.dom, 0, 0)
        }
        const onDragOver = (event) => {
            if (!s.dragging) return
            event.preventDefault()
            event.stopPropagation()
            event.dataTransfer.dropEffect = 'move'
            const spot = target(event)
            const box = view.dom.getBoundingClientRect()
            const hostBox = host.getBoundingClientRect()
            line.style.top = spot.y - 2 + 'px'
            line.style.left = box.left - hostBox.left + 'px'
            line.style.width = box.width + 'px'
            line.hidden = false
        }
        const onDrop = (event) => {
            if (!s.dragging) return
            event.preventDefault()
            event.stopPropagation()
            const from = s.pos
            const to = target(event).pos
            stopDrag()
            const node = view.state.doc.nodeAt(from)
            if (!node || to === from || to === from + node.nodeSize) return
            editor.chain().focus().command(({ tr }) => {
                tr.delete(from, from + node.nodeSize)
                tr.insert(to > from ? to - node.nodeSize : to, node)
                return true
            }).run()
        }
        const stopDrag = () => {
            s.dragging = false
            line.hidden = true
            handle.hidden = true
        }
        const onClick = () => {
            if (s.pos === null) return
            editor.chain().focus().setNodeSelection(s.pos).run()
        }

        host.addEventListener('dragover', onDragOver, true)
        host.addEventListener('drop', onDrop, true)
        // Toute la zone de l'éditeur, marge de gauche comprise : la poignée s'affiche aussi quand la souris arrive par elle.
        host.addEventListener('mousemove', show)
        host.addEventListener('mouseleave', hideSoon)
        handle.addEventListener('mouseenter', () => clearTimeout(s.hideTimer))
        handle.addEventListener('mouseleave', hideSoon)
        handle.addEventListener('dragstart', onDragStart)
        handle.addEventListener('dragend', stopDrag)
        handle.addEventListener('click', onClick)

        s.cleanup = () => {
            host.removeEventListener('mousemove', show)
            host.removeEventListener('mouseleave', hideSoon)
            host.removeEventListener('dragover', onDragOver, true)
            host.removeEventListener('drop', onDrop, true)
            handle.remove()
            line.remove()
        }
    },

    onDestroy() {
        this.storage.cleanup?.()
    },
})

/* ---------------------------------------------------------------- Barre de mise en forme de la sélection */

const MARKS = [
    { label: 'Gras', html: '<b>B</b>', mark: 'bold', need: 'toggleBold', run: (c) => c.toggleBold() },
    { label: 'Italique', html: '<i>I</i>', mark: 'italic', need: 'toggleItalic', run: (c) => c.toggleItalic() },
    { label: 'Souligné', html: '<u>U</u>', mark: 'underline', need: 'toggleUnderline', run: (c) => c.toggleUnderline() },
    { label: 'Barré', html: '<s>S</s>', mark: 'strike', need: 'toggleStrike', run: (c) => c.toggleStrike() },
    { label: 'Code', html: '&lt;/&gt;', mark: 'code', need: 'toggleCode', run: (c) => c.toggleCode() },
    { label: 'Surligner', html: '<span class="gn-bubble-hl">A</span>', mark: 'highlight', need: 'toggleHighlight', run: (c) => c.toggleHighlight() },
    { label: 'Lien', html: '🔗', mark: 'link', need: 'setLink', link: true },
]

const SelectionBar = Extension.create({
    name: 'gapSelectionBar',

    addStorage() {
        return { bar: null }
    },

    onCreate() {
        const editor = this.editor
        const bar = document.createElement('div')
        bar.className = 'gn-bubble'
        bar.hidden = true
        MARKS.filter((m) => typeof editor.commands[m.need] === 'function').forEach((m) => {
            const button = document.createElement('button')
            button.type = 'button'
            button.title = m.label
            button.dataset.mark = m.mark
            button.innerHTML = m.html
            button.addEventListener('mousedown', (e) => e.preventDefault())
            button.addEventListener('click', () => {
                if (m.link) {
                    const current = editor.getAttributes('link').href || ''
                    const href = window.prompt('Adresse du lien (vide pour le retirer)', current || 'https://')
                    if (href === null) return
                    const chain = editor.chain().focus().extendMarkRange('link')
                    ;(href.trim() === '' || href.trim() === 'https://' ? chain.unsetLink() : chain.setLink({ href: href.trim() })).run()
                } else {
                    m.run(editor.chain().focus()).run()
                }
                bubbleUpdate(editor, bar)
            })
            bar.appendChild(button)
        })
        document.body.appendChild(bar)
        this.storage.bar = bar
    },

    onDestroy() {
        this.storage.bar?.remove()
    },

    onSelectionUpdate() {
        bubbleUpdate(this.editor, this.storage.bar)
    },

    onBlur() {
        const bar = this.storage.bar
        setTimeout(() => {
            if (bar && !this.editor.isFocused) bar.hidden = true
        }, 150)
    },
})

function bubbleUpdate(editor, bar) {
    if (!bar) return
    const { selection } = editor.state
    const textual = !selection.empty && selection.$from.parent.inlineContent && !selection.node
        && selection.$from.parent.type.name !== 'codeBlock'
    if (!textual || !editor.isEditable) {
        bar.hidden = true
        return
    }
    bar.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', editor.isActive(b.dataset.mark)))
    bar.hidden = false
    const start = editor.view.coordsAtPos(selection.from)
    const end = editor.view.coordsAtPos(selection.to)
    const left = (start.left + end.left) / 2 - bar.offsetWidth / 2
    bar.style.left = Math.max(8, Math.min(left, window.innerWidth - bar.offsetWidth - 8)) + 'px'
    bar.style.top = Math.max(8, Math.min(start.top, end.top) - bar.offsetHeight - 8) + 'px'
}

/* ---------------------------------------------------------------- Ensemble chargé par Filament */

export default Extension.create({
    name: 'gapNotes',

    addExtensions() {
        return [
            TaskList,
            TaskItem.configure({
                nested: true,
                a11y: { checkboxLabel: (node, checked) => (checked ? 'Case cochée : ' : 'Case à cocher : ') + (node.textContent || 'vide') },
            }),
            SlashMenu,
            DragHandle,
            SelectionBar,
        ]
    },
})
