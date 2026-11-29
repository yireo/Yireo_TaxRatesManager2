<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Message\MessageInterface;
use Yireo\TaxRatesManager2\Provider\OnlineRates;
use Yireo\TaxRatesManager2\Provider\StoredRates;
use Yireo\TaxRatesManager2\Rate\Rate;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class AddTest extends AbstractControllerTestCase
{
    protected $resource = 'Yireo_TaxRatesManager2::index';
    protected $uri = 'backend/taxratesmanager/index/add';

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

    public function testPostWithInvalidCountryRedirectsWithError()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue(['country' => 'x"><img src=x>', 'percentage' => '21']);
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('tax/rate'));
        $this->assertSessionMessages($this->logicalNot($this->isEmpty()), MessageInterface::TYPE_ERROR);
    }

    public function testPostWithInvalidPercentageRedirectsWithError()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue(['country' => 'NL', 'percentage' => '121']);
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('tax/rate'));
        $this->assertSessionMessages($this->equalTo(['Invalid country or percentage']), MessageInterface::TYPE_ERROR);
        $this->assertNull($this->findRate('NL', 121.0));
    }

    public function testPostAddsRateWithOnlineCode()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue(['country' => 'NL', 'percentage' => '9']);
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('tax/rate'));
        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);

        $rate = $this->findRate('NL', 9.0);
        $this->assertNotNull($rate);
        $this->assertSame('TRM Test NL (reduced)', $rate->getCode());
        $this->assertSame('*', $rate->getPostcode());
    }

    public function testPostWithUnknownRateRedirectsWithError()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue(['country' => 'NL', 'percentage' => '15']);
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('tax/rate'));
        $this->assertSessionMessages($this->equalTo(['Unable to find rate']), MessageInterface::TYPE_ERROR);
        $this->assertNull($this->findRate('NL', 15.0));
    }

    private function findRate(string $countryId, float $percentage): ?Rate
    {
        foreach ($this->_objectManager->get(StoredRates::class)->getRates() as $rate) {
            if ($rate->getCountryId() === $countryId && $rate->getPercentage() === $percentage) {
                return $rate;
            }
        }

        return null;
    }
}
