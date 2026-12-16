<?php

namespace Jgroup\BankID\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Jgroup\BankID\BankIDServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected const BANKID = 'https://appapi2.test.bankid.com/rp/v6.0';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [BankIDServiceProvider::class];
    }
}
