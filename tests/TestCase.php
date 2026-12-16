<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Blocage hors France coupé par défaut ; les tests du blocage le remettent (CountryFilterTest).
        config(['gap.country_filter.enabled' => false, 'gap.allowed_email' => 'gerald@hybride-conseil.fr', 'gap.connector_emails' => '']);
    }

    /** Le compte autorisé, connecté. */
    protected function signIn(): User
    {
        $user = User::query()->forceCreate(['name' => 'Gérald Test', 'email' => 'gerald@hybride-conseil.fr']);
        $this->actingAs($user);

        return $user;
    }
}
