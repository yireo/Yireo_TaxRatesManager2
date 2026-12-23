<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Unit\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\TaxRatesManager2\Config\Config;
use Yireo\TaxRatesManager2\Util\CommandLine;

class ConfigTest extends TestCase
{
    /**
     * @dataProvider feedSourceProvider
     */
    #[DataProvider('feedSourceProvider')]
    public function testGetFeedUrlFromFeedSource(?string $feedSource, string $expectedFeed)
    {
        $config = $this->createConfig(['taxratesmanager/settings/feed_source' => $feedSource]);
        $this->assertSame(Config::PREFIX . $expectedFeed, $config->getFeedUrl());
    }

    public static function feedSourceProvider(): array
    {
        return [
            ['tax_rates_nl.csv', 'tax_rates_nl.csv'],
            ['tax_rates_us.csv', 'tax_rates_us.csv'],
            [null, 'tax_rates_eu.csv'],
            ['', 'tax_rates_eu.csv'],
            ['../../other-repo/master/evil.csv', 'tax_rates_eu.csv'],
            ['tax_rates_eu.csv?x=1', 'tax_rates_eu.csv'],
            ["tax_rates_nl.csv\n", 'tax_rates_eu.csv'],
            ['tax_rates_nl.json', 'tax_rates_eu.csv'],
        ];
    }

    public function testGetFeedUrlPrefersAlternativeFeedSource()
    {
        $config = $this->createConfig([
            'taxratesmanager/settings/alternative_feed_source' => 'https://example.com/feed.csv',
            'taxratesmanager/settings/feed_source' => 'tax_rates_nl.csv',
        ]);

        $this->assertSame('https://example.com/feed.csv', $config->getFeedUrl());
    }

    /**
     * @dataProvider fixAutomaticallyProvider
     */
    #[DataProvider('fixAutomaticallyProvider')]
    public function testFixAutomaticallyDependsOnCli(bool $isCli, string $backend, string $cron, bool $expected)
    {
        $config = $this->createConfig([
            'taxratesmanager/settings/fix_automatically_in_backend' => $backend,
            'taxratesmanager/settings/fix_automatically_in_cron' => $cron,
        ], $isCli);

        $this->assertSame($expected, $config->fixAutomatically());
    }

    public static function fixAutomaticallyProvider(): array
    {
        return [
            [false, '1', '0', false],
            [false, '0', '1', false],
            [false, '1', '1', false],
            [true, '1', '0', false],
            [true, '0', '1', true],
        ];
    }

    /**
     * @dataProvider allowCacheProvider
     */
    #[DataProvider('allowCacheProvider')]
    public function testAllowCacheIsDisabledInCli(bool $isCli, string $cache, bool $expected)
    {
        $config = $this->createConfig(['taxratesmanager/settings/cache' => $cache], $isCli);
        $this->assertSame($expected, $config->allowCache());
    }

    public static function allowCacheProvider(): array
    {
        return [
            [false, '1', true],
            [false, '0', false],
            [true, '1', false],
        ];
    }

    public function testSendEmail()
    {
        $this->assertTrue($this->createConfig(['taxratesmanager/settings/send_email' => '1'])->sendEmail());
        $this->assertFalse($this->createConfig(['taxratesmanager/settings/send_email' => '0'])->sendEmail());
    }

    public function testEmailFallsBackToGeneralContact()
    {
        $values = ['trans_email/ident_general/email' => 'general@example.com'];
        $this->assertSame('general@example.com', $this->createConfig($values)->email());

        $values['taxratesmanager/settings/email'] = 'tax@example.com';
        $this->assertSame('tax@example.com', $this->createConfig($values)->email());
    }

    public function testUpdateNameFromExistingItems()
    {
        $config = $this->createConfig(['taxratesmanager/settings/update_name' => '1']);
        $this->assertTrue($config->updateNameFromExistingItems());
        $this->assertFalse($this->createConfig([])->updateNameFromExistingItems());
    }

    private function createConfig(array $values, bool $isCli = false): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn (string $path) => $values[$path] ?? null);

        $commandLine = $this->createStub(CommandLine::class);
        $commandLine->method('isCli')->willReturn($isCli);

        return new Config($scopeConfig, $commandLine);
    }
}
