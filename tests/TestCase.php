<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    /**
     * Les tests n'ont pas besoin des assets compilés (npm run build). Un achat payé génère sa
     * facture (file `sync` en test) : le disque des factures est factice, aucun PDF n'est écrit
     * dans storage/.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake((string) config('billing.invoices.disk'));
    }
}
