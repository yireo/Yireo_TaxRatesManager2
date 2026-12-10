<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Provider;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Magento\Framework\App\Cache;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Yireo\TaxRatesManager2\Config\Config;
use Yireo\TaxRatesManager2\Provider\OnlineRates;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

class OnlineRatesTest extends TestCase
{
    private const HEADER = 'Code,Country,State,Zip/Post Code,Rate,Zip/Post is Range,Range From,Range To,default';
    private const FEED_URL = Config::PREFIX . 'trm_integration_test.csv';

    protected function tearDown(): void
    {
        $this->getObjectManager()->get(Cache::class)->remove($this->getCacheId());
    }

    public function testValidCsvIsParsedIntoRates()
    {
        $csv = implode("\n", [
            self::HEADER,
            '"Netherlands (standard)",NL,*,,21.0000,,,,',
            '',
            '"Netherlands (reduced)",NL,*,1234,9.0000,,,,',
            '',
        ]);

        $rates = $this->createOnlineRates([new Response(200, [], $csv)])->getRates();

        $this->assertCount(2, $rates);
        $this->assertSame('Netherlands (standard)', $rates[0]->getCode());
        $this->assertSame('NL', $rates[0]->getCountryId());
        $this->assertSame(21.0, $rates[0]->getPercentage());
        $this->assertSame(0, $rates[0]->getId());
        $this->assertSame('1234', $rates[1]->getPostcode());
        $this->assertSame(9.0, $rates[1]->getPercentage());
    }

    public function testCsvWithWindowsLineEndingsIsParsed()
    {
        $csv = implode("\r\n", [
            self::HEADER,
            '"Netherlands (standard)",NL,*,,21.0000,,,,',
        ]);

        $rates = $this->createOnlineRates([new Response(200, [], $csv)])->getRates();

        $this->assertCount(1, $rates);
        $this->assertSame(21.0, $rates[0]->getPercentage());
    }

    public function testHeaderWithWrongColumnCountIsRejected()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CSV header has 2 columns instead of 9');
        $this->createOnlineRates([new Response(200, [], "Code,Country\nfoo,NL")])->getRates();
    }

    public function testFetchedRatesAreSavedToCache()
    {
        $csv = self::HEADER . "\n" . '"Netherlands (standard)",NL,*,,21.0000,,,,';
        $this->createOnlineRates([new Response(200, [], $csv)], null, $this->createConfig())->getRates();

        $cache = $this->getObjectManager()->get(Cache::class);
        $json = $this->getObjectManager()->get(Json::class);
        $data = $json->unserialize((string)$cache->load($this->getCacheId()));
        $this->assertSame('Netherlands (standard)', $data[0]['code']);
        $this->assertSame('21.0000', $data[0]['rate']);
    }

    public function testCachedRatesAreUsedWithoutFetching()
    {
        $cache = $this->getObjectManager()->get(Cache::class);
        $json = $this->getObjectManager()->get(Json::class);
        $cache->save(
            $json->serialize([['code' => 'Cached NL', 'country' => 'NL', 'zip' => '*', 'rate' => '21.0000']]),
            $this->getCacheId()
        );

        $handler = new MockHandler([new Response(500)]);
        $rates = $this->createOnlineRates([], $handler, $this->createConfig())->getRates();

        $this->assertSame(1, $handler->count(), 'No request should have been sent');
        $this->assertCount(1, $rates);
        $this->assertSame('Cached NL', $rates[0]->getCode());
    }

    public function testInvalidRowsAreSkipped()
    {
        $csv = implode("\n", [
            self::HEADER,
            '"Netherlands (standard)",NL,*,,21.0000,,,,',
            '"<img src=x onerror=alert(1)>",NL,*,,21.0000,,,,',
            '"Evil country","x""><img src=x>",*,,21.0000,,,,',
            '"Too much",NL,*,,250.0000,,,,',
            '"Belgium (standard)",BE,*,,21.0000,,,,',
        ]);

        $rates = $this->createOnlineRates([new Response(200, [], $csv)])->getRates();

        $codes = array_map(fn ($rate) => $rate->getCode(), $rates);
        $this->assertSame(['Netherlands (standard)', 'Belgium (standard)'], $codes);
    }

    public function testUnexpectedHeaderDoesNotLeakResponseContent()
    {
        $secret = 'internal-secret-value';
        try {
            $this->createOnlineRates([new Response(200, [], $secret . "\nfoo")])->getRates();
            $this->fail('Expected an exception for an invalid CSV header');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringNotContainsString($secret, $exception->getMessage());
        }
    }

    public function testRedirectToPrivateAddressIsRejected()
    {
        $this->expectException(LocalizedException::class);
        $responses = [new Response(302, ['Location' => 'https://169.254.169.254/latest/meta-data/'])];
        $this->createOnlineRates($responses)->getRates();
    }

    public function testFailedRequestIsWrappedInLocalizedException()
    {
        $this->expectException(LocalizedException::class);
        $this->createOnlineRates([new Response(500)])->getRates();
    }

    /**
     * @magentoConfigFixture taxratesmanager/settings/alternative_feed_source http://8.8.8.8/feed.csv
     * @magentoConfigFixture current_store taxratesmanager/settings/alternative_feed_source http://8.8.8.8/feed.csv
     */
    public function testInsecureAlternativeFeedIsRejectedBeforeFetching()
    {
        $handler = new MockHandler([new Response(200, [], self::HEADER)]);
        $this->expectException(LocalizedException::class);

        try {
            $this->createOnlineRates([], $handler)->getRates();
        } finally {
            $this->assertSame(1, $handler->count(), 'No request should have been sent');
        }
    }

    private function createOnlineRates(
        array $responses,
        ?MockHandler $handler = null,
        ?Config $config = null
    ): OnlineRates {
        $handler = $handler ?? new MockHandler($responses);
        $client = new Client(['handler' => HandlerStack::create($handler)]);

        $arguments = ['client' => $client];
        if ($config) {
            $arguments['config'] = $config;
        }

        return $this->getObjectManager()->create(OnlineRates::class, $arguments);
    }

    private function createConfig(): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('allowCache')->willReturn(true);
        $config->method('getFeedUrl')->willReturn(self::FEED_URL);

        return $config;
    }

    private function getCacheId(): string
    {
        return 'TAXRATESMANAGER_' . md5(self::FEED_URL);
    }
}
