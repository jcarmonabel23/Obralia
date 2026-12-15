<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Protección: las pruebas borran y recrean tablas; jamás contra una base que no sea la de pruebas.
        $db = config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with((string) $db, '_test')) {
            fwrite(STDERR, "\nABORTADO: las pruebas deben usar una base *_test (configurada: {$db}).\n");
            exit(1);
        }
    }
}
