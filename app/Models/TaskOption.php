<?php

namespace App\Models;

use App\Enums\TaskOptionField;
use Illuminate\Database\Eloquent\Model;

/** Valeur d'une liste modifiable des tâches (Type, Action, Canal, Quand). */
class TaskOption extends Model
{
    protected $fillable = ['field', 'label', 'sort'];

    protected function casts(): array
    {
        return ['field' => TaskOptionField::class];
    }

    /** @return array<int, string> id => libellé, dans l'ordre choisi */
    public static function choices(TaskOptionField $field): array
    {
        return self::query()->where('field', $field)->orderBy('sort')->orderBy('label')->pluck('label', 'id')->all();
    }
}
