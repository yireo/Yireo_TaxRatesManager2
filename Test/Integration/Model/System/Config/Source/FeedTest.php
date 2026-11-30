<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Model\System\Config\Source;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use Yireo\TaxRatesManager2\Model\System\Config\Source\Feed;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

class FeedTest extends TestCase
{
    public function testValidFeedsAreReturnedAsOptions()
    {
        $feeds = ['tax_rates_eu.csv', 'tax_rates_nl.csv', '../evil.csv', 42, 'feed.json'];
        $body = $this->getObjectManager()->get(Json::class)->serialize(['feeds' => $feeds]);
        $options = $this->createFeed(new Response(200, [], $body))->toOptionArray();

        $this->assertSame([
            ['value' => 'tax_rates_eu.csv', 'label' => 'tax_rates_eu.csv'],
            ['value' => 'tax_rates_nl.csv', 'label' => 'tax_rates_nl.csv'],
        ], $options);
    }

    /**
     * @dataProvider invalidResponseProvider
     */
    #[DataProvider('invalidResponseProvider')]
    public function testInvalidResponseFallsBackToDefaultFeed(int $status, string $body)
    {
        $options = $this->createFeed(new Response($status, [], $body))->toOptionArray();

        $this->assertSame([['value' => 'tax_rates_eu.csv', 'label' => 'tax_rates_eu.csv']], $options);
    }

    public static function invalidResponseProvider(): array
    {
        return [
            [500, ''],
            [200, 'not json'],
            [200, '{"foo":"bar"}'],
            [200, '{"feeds":"tax_rates_nl.csv"}'],
            [200, '{"feeds":["../evil.csv"]}'],
            [302, ''],
        ];
    }

    private function createFeed(Response $response): Feed
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([$response]))]);

        return $this->getObjectManager()->create(Feed::class, ['client' => $client]);
    }
}
