<?php

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Tests gaan nooit naar het internet:
// - phpunit.xml zet een lege client id en een nep-adres (https://uitdatabank.test)
// - preventStrayRequests(): een request zonder Http::fake() geeft een fout
// - tests die publiq nodig hebben gebruiken Http::fake()
pest()->extend(TestCase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Feature');
