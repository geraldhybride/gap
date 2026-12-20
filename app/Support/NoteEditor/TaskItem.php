<?php

namespace App\Support\NoteEditor;

use Tiptap\Nodes\TaskItem as BaseTaskItem;

/**
 * Case d'une liste à cocher (0.9.0). L'éditeur écrit l'état dans « data-checked="true" » : la version de tiptap-php
 * le lirait dans un attribut « checked » absent, et la case serait décochée à chaque enregistrement.
 */
class TaskItem extends BaseTaskItem
{
    public function addAttributes()
    {
        return [
            'checked' => [
                'default' => false,
                'parseHTML' => fn ($DOMNode) => $DOMNode->getAttribute('data-checked') === 'true',
                'renderHTML' => fn ($attributes) => ['data-checked' => ($attributes->checked ?? false) ? 'true' : 'false'],
            ],
        ];
    }
}
