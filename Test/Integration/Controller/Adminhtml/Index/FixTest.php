<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Message\MessageInterface;
use Magento\Tax\Model\Calculation\RateRegistry;
use Yireo\TaxRatesManager2\Provider\OnlineRates;
use Yireo\TaxRatesManager2\Provider\StoredRates;
use Yireo\TaxRatesManager2\Rate\Rate;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class FixTest extends AbstractControllerTestCase
{
    protected $resource = 'Yireo_TaxRatesManager2::index';
    protected $uri = 'backend/taxratesmanager/index/fix';

    protected function setUp(): void
    {
        parent::setUp();

        $onlineRates = $this->createStub(OnlineRates::class);
        $onlineRates->method('getRates')->willReturn([
            new Rate(0, 'TRM Test NL (standard)', 'NL', '*', 21.0),
            new Rate(0, 'TRM Test NL (reduced)', 'NL', '*', 9.0),
        ]);
        $this->_objectManager->addSharedInstance($onlineRates, OnlineRates::class);
    }

    protected function tearDown(): void
    {
        $this->_objectManager->removeSharedInstance(OnlineRates::class);
        parent::tearDown();
    }

    public function testPostWithInvalidIdRedirectsWithError()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue('id', '0');
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('tax/rate'));
        $this->assertSessionMessages($this->logicalNot($this->isEmpty()), MessageInterface::TYPE_ERROR);
    }

    public function testPostWithUnknownIdRedirectsWithError()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue('id', '999999');
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('tax/rate'));
        $this->assertSessionMessages($this->logicalNot($this->isEmpty()), MessageInterface::TYPE_ERROR);
    }

    public function testPostFixesIncorrectRate()
    {
        $id = $this->createStoredRate(20.0);

        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue('id', (string)$id);
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('tax/rate'));
        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);
        $this->assertSame(21.0, $this->_objectManager->get(StoredRates::class)->getRateById($id)->getPercentage());
    }

    public function testPostFixesLowRateToClosestOnlineRate()
    {
        $id = $this->createStoredRate(3.0);

        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue('id', (string)$id);
        $this->dispatch($this->uri);

        $this->assertSame(9.0, $this->_objectManager->get(StoredRates::class)->getRateById($id)->getPercentage());
    }

    private function createStoredRate(float $percentage): int
    {
        $storedRates = $this->_objectManager->get(StoredRates::class);
        $storedRates->saveRate(new Rate(0, 'TRM Test NL', 'NL', '*', $percentage));

        foreach ($storedRates->getRates() as $rate) {
            if ($rate->getCode() === 'TRM Test NL') {
                $this->_objectManager->get(RateRegistry::class)->removeTaxRate($rate->getId());
                return $rate->getId();
            }
        }

        $this->fail('Stored rate was not created');
    }
}
