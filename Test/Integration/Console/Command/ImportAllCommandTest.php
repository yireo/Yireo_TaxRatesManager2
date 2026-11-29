<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\TaxRatesManager2\Console\Command\ImportAllCommand;
use Yireo\TaxRatesManager2\Provider\OnlineRates;
use Yireo\TaxRatesManager2\Provider\StoredRates;
use Yireo\TaxRatesManager2\Rate\Rate;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

class ImportAllCommandTest extends TestCase
{
    public function testCommandIsRegistered()
    {
        $commands = $this->getObjectManager()->get(CommandListInterface::class)->getCommands();

        $this->assertArrayHasKey('yireo_taxratesmanager2_import_all_command', $commands);
        $command = $commands['yireo_taxratesmanager2_import_all_command'];
        $this->assertInstanceOf(ImportAllCommand::class, $command);
        $this->assertSame('yireo_taxratesmanager:import:all', $command->getName());
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testCommandImportsAllOnlineRates()
    {
        $onlineRates = $this->createStub(OnlineRates::class);
        $onlineRates->method('getRates')->willReturn([
            new Rate(0, 'TRM Test NL', 'NL', '*', 21.0),
            new Rate(0, 'TRM Test BE', 'BE', '', 21.0),
        ]);

        $command = $this->getObjectManager()->create(ImportAllCommand::class, [
            'onlineRatesProvider' => $onlineRates,
        ]);
        $commandTester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $commandTester->execute([]));

        $codes = array_map(
            fn (Rate $rate) => $rate->getCode(),
            $this->getObjectManager()->get(StoredRates::class)->getRates()
        );
        $this->assertContains('TRM Test NL', $codes);
        $this->assertContains('TRM Test BE', $codes);
    }
}
