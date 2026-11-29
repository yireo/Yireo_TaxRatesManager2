<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Config\Frontend;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\LayoutInterface;
use Yireo\TaxRatesManager2\Config\Frontend\Funding;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

/**
 * @magentoAppArea adminhtml
 */
class FundingTest extends TestCase
{
    public function testRenderOutputsFundingTemplate()
    {
        $block = $this->getObjectManager()->get(LayoutInterface::class)->createBlock(Funding::class);
        $html = $block->render($this->createStub(AbstractElement::class));

        $this->assertStringContainsString('class="yireo-funding"', $html);
        $this->assertStringContainsString('https://github.com/sponsors/yireo', $html);
    }
}
