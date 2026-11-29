<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Check;

use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Yireo\TaxRatesManager2\Api\LoggerInterface;
use Yireo\TaxRatesManager2\Check\Check;
use Yireo\TaxRatesManager2\Logger\Messages;
use Magento\Tax\Model\Calculation\RateRegistry;
use Yireo\TaxRatesManager2\Provider\OnlineRates;
use Yireo\TaxRatesManager2\Provider\StoredRates;
use Yireo\TaxRatesManager2\Rate\Rate;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class CheckTest extends TestCase
{
    public function testLoggerIsMessagesInAdminhtml()
    {
        $this->assertInstanceOf(Messages::class, $this->getObjectManager()->get(LoggerInterface::class));
    }

    public function testExecuteAddsVerboseMessages()
    {
        $this->createStoredRate('TRM Test NL', 21.0);

        $check = $this->createCheck([new Rate(0, 'Netherlands (standard)', 'NL', '*', 21.0)]);
        $check->setVerbosity(1);
        $check->execute();

        $notices = $this->getMessages(MessageInterface::TYPE_NOTICE);
        $this->assertContains('Found stored rate: TRM Test NL = 21', $notices);
        $this->assertContains('Found online rate: Netherlands (standard) = 21', $notices);
    }

    public function testExecuteWarnsAboutMissingOnlineRates()
    {
        $this->createCheck([])->execute();

        $warnings = $this->getMessages(MessageInterface::TYPE_WARNING);
        $this->assertContains('No online rates found', $warnings);
        $this->assertNotContains('No stored rates found', $warnings);
    }

    public function testExecuteAddsFixAndAddActions()
    {
        $id = $this->createStoredRate('TRM Test NL', 20.0);

        $this->createCheck([
            new Rate(0, 'Netherlands (standard)', 'NL', '*', 21.0),
            new Rate(0, 'Belgium (standard)', 'BE', '*', 21.0),
        ])->execute();

        $warnings = $this->getWarningData();

        $fixWarning = $this->findWarning($warnings, 'Existing rate "TRM Test NL" (20%) seems incorrect.');
        $this->assertStringContainsString('Perhaps it should be 21%?', $fixWarning['msg']);
        $this->assertStringContainsString('taxratesmanager/index/fix', $fixWarning['action_url']);
        $this->assertSame(['id' => $id], $fixWarning['action_params']);
        $this->assertNotEmpty($fixWarning['form_key']);

        $addWarning = $this->findWarning($warnings, 'A new rate "Belgium (standard)" (21%)');
        $this->assertStringContainsString('taxratesmanager/index/add', $addWarning['action_url']);
        $this->assertSame(['country' => 'BE', 'percentage' => 21.0], $addWarning['action_params']);
    }

    public function testExecuteFixesRatesAutomatically()
    {
        $id = $this->createStoredRate('TRM Test NL', 20.0);

        $check = $this->createCheck([
            new Rate(0, 'Netherlands (standard)', 'NL', '*', 21.0),
            new Rate(0, 'TRM Test BE', 'BE', '*', 21.0),
        ]);
        $check->setFixAutomatically(true);
        $check->execute();

        $storedRates = $this->getObjectManager()->get(StoredRates::class);
        $this->assertSame(21.0, $storedRates->getRateById($id)->getPercentage());

        $codes = array_map(fn (Rate $rate) => $rate->getCode(), $storedRates->getRates());
        $this->assertContains('TRM Test BE', $codes);

        $successes = $this->getMessages(MessageInterface::TYPE_SUCCESS);
        $this->assertContains('Automatically corrected existing rate to 21%: TRM Test NL', $successes);
        $this->assertContains('Automatically saved a new rate 21: TRM Test BE', $successes);
    }

    private function createCheck(array $onlineRates): Check
    {
        $this->getObjectManager()->get(ManagerInterface::class)->getMessages(true);

        $onlineRatesProvider = $this->createStub(OnlineRates::class);
        $onlineRatesProvider->method('getRates')->willReturn($onlineRates);

        $check = $this->getObjectManager()->create(Check::class, ['onlineRatesProvider' => $onlineRatesProvider]);
        $check->setFixAutomatically(false);

        return $check;
    }

    private function createStoredRate(string $code, float $percentage): int
    {
        $storedRates = $this->getObjectManager()->get(StoredRates::class);
        $storedRates->saveRate(new Rate(0, $code, 'NL', '*', $percentage));

        foreach ($storedRates->getRates() as $rate) {
            if ($rate->getCode() === $code) {
                $this->getObjectManager()->get(RateRegistry::class)->removeTaxRate($rate->getId());
                return $rate->getId();
            }
        }

        $this->fail('Stored rate was not created');
    }

    /**
     * @return string[]
     */
    private function getMessages(string $type): array
    {
        return array_map(
            fn (array $data) => $data['msg'],
            $this->getMessageData($type)
        );
    }

    /**
     * @return array[]
     */
    private function getWarningData(): array
    {
        return $this->getMessageData(MessageInterface::TYPE_WARNING);
    }

    /**
     * @return array[]
     */
    private function getMessageData(string $type): array
    {
        $messageManager = $this->getObjectManager()->get(ManagerInterface::class);
        $data = [];
        foreach ($messageManager->getMessages()->getItemsByType($type) as $message) {
            $data[] = $message->getData() ?: ['msg' => $message->getText()];
        }

        return $data;
    }

    private function findWarning(array $warnings, string $text): array
    {
        foreach ($warnings as $warning) {
            if (str_contains($warning['msg'], $text)) {
                return $warning;
            }
        }

        $this->fail(sprintf('No warning containing "%s" found', $text));
    }
}
