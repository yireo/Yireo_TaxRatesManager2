<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Cron;

use RuntimeException;
use Magento\TestFramework\Mail\Template\TransportBuilderMock;
use Yireo\TaxRatesManager2\Check\Check;
use Yireo\TaxRatesManager2\Cron\CheckRunner;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

class CheckRunnerTest extends TestCase
{
    protected function setUp(): void
    {
        $this->getTransportBuilder()->clean();
    }

    /**
     * @magentoConfigFixture taxratesmanager/settings/send_email 1
     * @magentoConfigFixture current_store taxratesmanager/settings/send_email 1
     */
    public function testNoMailIsSentWithoutOutput()
    {
        $this->assertFalse($this->createCheckRunner('')->execute());
        $this->assertNull($this->getTransportBuilder()->getSentMessage());
    }

    /**
     * @magentoConfigFixture taxratesmanager/settings/send_email 0
     * @magentoConfigFixture current_store taxratesmanager/settings/send_email 0
     */
    public function testNoMailIsSentWhenDisabled()
    {
        $this->assertFalse($this->createCheckRunner("WARNING: foobar\n")->execute());
        $this->assertNull($this->getTransportBuilder()->getSentMessage());
    }

    /**
     * @magentoConfigFixture taxratesmanager/settings/send_email 1
     * @magentoConfigFixture current_store taxratesmanager/settings/send_email 1
     * @magentoConfigFixture taxratesmanager/settings/email tax@example.com
     * @magentoConfigFixture current_store taxratesmanager/settings/email tax@example.com
     */
    public function testMailWithOutputIsSentToConfiguredEmail()
    {
        $this->assertTrue($this->createCheckRunner("WARNING: foobar\n")->execute());

        $message = $this->getTransportBuilder()->getSentMessage();
        $this->assertNotNull($message);

        $recipients = array_map(fn ($address) => $address->getEmail(), $message->getTo());
        $this->assertSame(['tax@example.com'], $recipients);
        $this->assertStringContainsString('WARNING: foobar', $message->getBodyText());
    }

    public function testOutputBufferIsClosedWhenCheckFails()
    {
        $check = $this->createMock(Check::class);
        $check->method('execute')->willThrowException(new RuntimeException('Feed down'));
        $checkRunner = $this->getObjectManager()->create(CheckRunner::class, ['check' => $check]);

        $level = ob_get_level();
        try {
            $checkRunner->execute();
            $this->fail('Expected exception was not thrown');
        } catch (RuntimeException $exception) {
            $this->assertSame('Feed down', $exception->getMessage());
        }

        $this->assertSame($level, ob_get_level());
    }

    private function createCheckRunner(string $output): CheckRunner
    {
        $check = $this->createMock(Check::class);
        $check->method('execute')->willReturnCallback(function () use ($output) {
            echo $output;
            return true;
        });

        return $this->getObjectManager()->create(CheckRunner::class, ['check' => $check]);
    }

    private function getTransportBuilder(): TransportBuilderMock
    {
        return $this->getObjectManager()->get(TransportBuilderMock::class);
    }
}
