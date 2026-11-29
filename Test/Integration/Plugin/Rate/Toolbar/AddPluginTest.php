<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Integration\Plugin\Rate\Toolbar;

use Magento\Backend\Block\Widget\Button\ButtonList;
use Magento\Backend\Block\Widget\Button\Item;
use Magento\Backend\Block\Widget\Button\ToolbarInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Tax\Block\Adminhtml\Rate\Toolbar\Add;
use Yireo\TaxRatesManager2\Plugin\Rate\Toolbar\AddPlugin;
use Yireo\TaxRatesManager2\Test\Integration\TestCase;

/**
 * @magentoAppArea adminhtml
 */
class AddPluginTest extends TestCase
{
    public function testPluginIsRegistered()
    {
        $pluginList = $this->getObjectManager()->get(PluginListInterface::class);
        $pluginInfo = $pluginList->get(Add::class, []);

        $this->assertArrayHasKey('add_clean_button', $pluginInfo);
        $this->assertSame(AddPlugin::class, $pluginInfo['add_clean_button']['instance']);
    }

    public function testCleanButtonIsAddedWhenAllowed()
    {
        $buttonList = $this->getObjectManager()->create(ButtonList::class);
        $subject = $this->getObjectManager()->create(Add::class);

        $toolbar = $this->createMock(ToolbarInterface::class);
        $toolbar->expects($this->once())->method('pushButtons')->with($subject, $buttonList);

        $this->createPlugin(true, $buttonList, $toolbar)->beforeSetLayout($subject);

        $button = $this->findButton($buttonList, 'clean');
        $this->assertNotNull($button);
        $this->assertSame('Clean Existing Rates', (string)$button->getData('label'));
        $this->assertStringContainsString('deleteConfirm(', $button->getData('onclick'));
        $this->assertStringContainsString('taxratesmanager\\u002Findex\\u002Fclean', $button->getData('onclick'));
    }

    public function testCleanButtonIsNotAddedWithoutPermission()
    {
        $buttonList = $this->getObjectManager()->create(ButtonList::class);
        $subject = $this->getObjectManager()->create(Add::class);

        $toolbar = $this->createMock(ToolbarInterface::class);
        $toolbar->expects($this->never())->method('pushButtons');

        $this->createPlugin(false, $buttonList, $toolbar)->beforeSetLayout($subject);

        $this->assertNull($this->findButton($buttonList, 'clean'));
    }

    private function createPlugin(bool $allowed, ButtonList $buttonList, ToolbarInterface $toolbar): AddPlugin
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            fn (string $resource) => $resource !== 'Yireo_TaxRatesManager2::clean' || $allowed
        );

        return $this->getObjectManager()->create(AddPlugin::class, [
            'buttonList' => $buttonList,
            'toolbar' => $toolbar,
            'authorization' => $authorization,
        ]);
    }

    private function findButton(ButtonList $buttonList, string $id): ?Item
    {
        foreach ($buttonList->getItems() as $items) {
            foreach ($items as $item) {
                if ($item->getId() === $id) {
                    return $item;
                }
            }
        }

        return null;
    }
}
