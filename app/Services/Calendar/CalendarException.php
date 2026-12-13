<?php

namespace App\Services\Calendar;

use RuntimeException;

/** Erreur de Google Agenda, avec un message en français prêt à afficher. */
class CalendarException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
