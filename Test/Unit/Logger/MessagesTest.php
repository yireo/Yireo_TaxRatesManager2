<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Test\Unit\Logger;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Message\ManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\TaxRatesManager2\Logger\Messages;

class MessagesTest extends TestCase
{
    public function testSimpleMessagesAreForwardedToMessageManager()
    {
        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())->method('addNoticeMessage')->with('info message');
        $messageManager->expects($this->once())->method('addSuccessMessage')->with('success message');
        $messageManager->expects($this->once())->method('addErrorMessage')->with('error message');

        $messages = new Messages($messageManager, $this->createStub(FormKey::class));
        $messages->info('info message');
        $messages->success('success message');
        $messages->error('error message');
    }

    public function testWarningWithoutActionOnlyContainsMessage()
    {
        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())
            ->method('addComplexWarningMessage')
            ->with('htmlWarning', ['msg' => 'warning message']);

        $formKey = $this->createMock(FormKey::class);
        $formKey->expects($this->never())->method('getFormKey');

        (new Messages($messageManager, $formKey))->warning('warning message');
    }

    public function testWarningWithActionContainsFormData()
    {
        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())
            ->method('addComplexWarningMessage')
            ->with('htmlWarning', [
                'msg' => 'warning message',
                'action_url' => 'https://example.com/fix',
                'action_label' => 'Fix this now',
                'action_params' => ['id' => 42],
                'form_key' => 'abc123',
            ]);

        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn('abc123');

        (new Messages($messageManager, $formKey))->warning('warning message', [
            'url' => 'https://example.com/fix',
            'label' => 'Fix this now',
            'params' => ['id' => 42],
        ]);
    }

    public function testWarningActionLabelFallsBackToUrl()
    {
        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->expects($this->once())
            ->method('addComplexWarningMessage')
            ->with('htmlWarning', $this->callback(function (array $data): bool {
                return $data['action_label'] === 'https://example.com/fix' && $data['action_params'] === [];
            }));

        $messages = new Messages($messageManager, $this->createStub(FormKey::class));
        $messages->warning('warning message', ['url' => 'https://example.com/fix']);
    }
}
