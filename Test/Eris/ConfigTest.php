<?php

declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Yireo\TaxRatesManager2\Config\Config;
use Yireo\TaxRatesManager2\Util\CommandLine;

final class ConfigTest extends TestCase
{
    use TestTrait;

    public function testLegacyBackendSettingDoesNotAffectAutomaticFixes(): void
    {
        $this->forAll(
            Generators::bool(),
            Generators::elements(null, false, true, '0', '1'),
            Generators::elements(null, false, true, '0', '1')
        )->then(function (bool $isCli, mixed $cron, mixed $legacyBackend): void {
            $scopeConfig = $this->createStub(ScopeConfigInterface::class);
            $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path): mixed => match ($path) {
                'taxratesmanager/settings/fix_automatically_in_backend' => $legacyBackend,
                'taxratesmanager/settings/fix_automatically_in_cron' => $cron,
                default => null,
            });

            $commandLine = $this->createStub(CommandLine::class);
            $commandLine->method('isCli')->willReturn($isCli);
            $config = new Config($scopeConfig, $commandLine);

            $expected = $isCli && in_array($cron, [true, '1'], true);
            self::assertSame($expected, $config->fixAutomatically());
        });
    }
}
