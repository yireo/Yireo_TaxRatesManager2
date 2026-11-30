<?php declare(strict_types=1);

namespace Yireo\TaxRatesManager2\Config\Backend;

use Magento\Cron\Model\Schedule;
use Magento\Cron\Model\ScheduleFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\CronException;
use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

class CronSchedule extends Value
{
    private const LIMITS = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];

    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly ScheduleFactory $scheduleFactory,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function beforeSave()
    {
        $value = trim((string)$this->getValue(), " \f\n\r\t\v\x00");
        $this->setValue($value);

        if ($value !== '') {
            $this->validate($value);
        }

        return parent::beforeSave();
    }

    private function validate(string $value): void
    {
        try {
            $schedule = $this->scheduleFactory->create();
            $schedule->setCronExpr($value);
            foreach (array_slice($schedule->getCronExprArr(), 0, 5) as $index => $part) {
                $schedule->matchCronExpression($part, 0);
                $this->validateRange($schedule, (string)$part, ...self::LIMITS[$index]);
            }
        } catch (CronException $exception) {
            throw new ValidatorException(
                __('Invalid cron schedule "%1": %2', $value, $exception->getMessage())
            );
        }
    }

    private function validateRange(Schedule $schedule, string $part, int $min, int $max): void
    {
        foreach (explode(',', $part) as $element) {
            $range = explode('/', $element)[0];
            if ($range === '*') {
                continue;
            }

            foreach (explode('-', $range) as $token) {
                $number = $schedule->getNumeric($token);
                if ($number === false || (int)$number < $min || (int)$number > $max) {
                    throw new CronException(
                        __('Value "%1" is out of range, expecting %2-%3', $token, $min, $max)
                    );
                }
            }
        }
    }
}
