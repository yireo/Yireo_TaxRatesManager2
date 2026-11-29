<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Unit\Logger;

use PHPUnit\Framework\TestCase;
use Yireo\TaxRatesManager2\Logger\Console;

class ConsoleTest extends TestCase
{
    public function testMessagesArePrefixedWithTheirLevel()
    {
        $this->expectOutputString("INFO: a\nSUCCESS: b\nWARNING: c\nERROR: d\n");

        $console = new Console();
        $console->info('a');
        $console->success('b');
        $console->warning('c', ['url' => 'https://example.com/']);
        $console->error('d');
    }
}
