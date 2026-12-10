<?php
declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Provider;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Tax\Model\Calculation\RateRegistry;
use Yireo\TaxRatesManager2\Provider\StoredRates;
use Yireo\TaxRatesManager2\Rate\Rate;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

/**
 * Class StoredRatesTest
 */
class StoredRatesTest extends TestCase
{
    public function testIfUsRatesExistByDefault()
    {
        /** @var StoredRates $storedRates */
        $storedRates = $this->getObjectManager()->get(StoredRates::class);
        $rates = (array) $storedRates->getRates();
        $this->assertNotEmpty($rates);
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testSaveRateCreatesNewRateWithWildcardPostcode()
    {
        $storedRates = $this->getObjectManager()->get(StoredRates::class);
        $storedRates->saveRate(new Rate(0, 'TRM Test NL', 'NL', '', 21.0));

        $rate = $this->findRateByCode('TRM Test NL');
        $this->assertNotNull($rate);
        $this->assertGreaterThan(0, $rate->getId());
        $this->assertSame('NL', $rate->getCountryId());
        $this->assertSame('*', $rate->getPostcode());
        $this->assertSame(21.0, $rate->getPercentage());

        $loadedRate = $storedRates->getRateById($rate->getId());
        $this->assertSame('TRM Test NL', $loadedRate->getCode());
        $this->assertSame(21.0, $loadedRate->getPercentage());
    }

    /**
     * @magentoDbIsolation enabled
     * @magentoConfigFixture taxratesmanager/settings/update_name 0
     * @magentoConfigFixture current_store taxratesmanager/settings/update_name 0
     */
    public function testSaveRateKeepsExistingCodeByDefault()
    {
        $id = $this->createRate('TRM Test NL');

        $storedRates = $this->getObjectManager()->get(StoredRates::class);
        $storedRates->saveRate(new Rate($id, 'TRM Test NL renamed', 'NL', '*', 9.0));

        $rate = $storedRates->getRateById($id);
        $this->assertSame('TRM Test NL', $rate->getCode());
        $this->assertSame(9.0, $rate->getPercentage());
    }

    /**
     * @magentoDbIsolation enabled
     * @magentoConfigFixture taxratesmanager/settings/update_name 1
     * @magentoConfigFixture current_store taxratesmanager/settings/update_name 1
     */
    public function testSaveRateUpdatesCodeWhenConfigured()
    {
        $id = $this->createRate('TRM Test NL');

        $storedRates = $this->getObjectManager()->get(StoredRates::class);
        $storedRates->saveRate(new Rate($id, 'TRM Test NL renamed', 'NL', '*', 9.0));

        $this->assertSame('TRM Test NL renamed', $storedRates->getRateById($id)->getCode());
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testDeleteRateRemovesRate()
    {
        $id = $this->createRate('TRM Test NL');

        $storedRates = $this->getObjectManager()->get(StoredRates::class);
        $storedRates->deleteRate($storedRates->getRateById($id));
        $this->getObjectManager()->get(RateRegistry::class)->removeTaxRate($id);

        $this->assertNull($this->findRateByCode('TRM Test NL'));
        $this->expectException(NoSuchEntityException::class);
        $storedRates->getRateById($id);
    }

    /**
     * Magento keeps the saved tax rate in its registry with the region "*", which fails validation on the next
     * save within the same request, so the registry is cleared like it would be in a new request
     */
    private function createRate(string $code): int
    {
        $this->getObjectManager()->get(StoredRates::class)->saveRate(new Rate(0, $code, 'NL', '*', 21.0));
        $id = $this->findRateByCode($code)->getId();
        $this->getObjectManager()->get(RateRegistry::class)->removeTaxRate($id);

        return $id;
    }

    private function findRateByCode(string $code): ?Rate
    {
        foreach ($this->getObjectManager()->get(StoredRates::class)->getRates() as $rate) {
            if ($rate->getCode() === $code) {
                return $rate;
            }
        }

        return null;
    }
}
