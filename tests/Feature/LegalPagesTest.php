<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_privacy_and_data_deletion_pages_are_public(): void
    {
        $this->get('/privacidade')->assertOk()->assertSee('Política de Privacidade')->assertSee('/exclusao-de-dados');
        $this->get('/exclusao-de-dados')->assertOk()->assertSee('Desconectar');
    }
}
