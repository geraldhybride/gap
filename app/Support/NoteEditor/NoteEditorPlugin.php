<?php

namespace App\Support\NoteEditor;

use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Icons\Heroicon;
use Tiptap\Nodes\TaskList;

/**
 * Éditeur des notes (0.9.0) : ajoute à l'éditeur de Filament les gestes proches de Notion, écrits dans
 * resources/js/notes-editor/index.js (menu « / », cases à cocher, poignée de déplacement, barre de sélection) et
 * compilés dans public/js/gap/notes-editor.js. Côté serveur : les listes de cases, pour que l'enregistrement et
 * l'affichage les gardent (à donner aussi au rendu, voir ClientNote::bodyHtml()).
 */
final class NoteEditorPlugin implements RichContentPlugin
{
    public const SCRIPT = 'js/gap/notes-editor.js';

    public static function make(): self
    {
        return new self;
    }

    public function getTipTapPhpExtensions(): array
    {
        return [new TaskList, new TaskItem];
    }

    public function getTipTapJsExtensions(): array
    {
        return [asset(self::SCRIPT).'?v='.@filemtime(public_path(self::SCRIPT))];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('taskList')->label('Liste de cases à cocher')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->jsHandler('$getEditor()?.chain().focus().toggleTaskList().run()'),
        ];
    }

    public function getEditorActions(): array
    {
        return [];
    }
}
