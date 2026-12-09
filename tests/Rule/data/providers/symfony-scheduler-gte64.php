<?php declare(strict_types = 1);

namespace Symfony;

use Symfony\Component\Scheduler\Attribute\AsCronTask;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

#[AsCronTask(expression: '0 * * * *', method: 'run')]
class MyCronTaskWithMethod {
    public function __construct() {}
    public function run(): void {}
    public function dead(): void {} // error: Unused Symfony\MyCronTaskWithMethod::dead
}

#[AsCronTask('0 * * * *', null, null, null, 'default', 'runPositional')]
class MyCronTaskWithPositionalMethod {
    public function runPositional(): void {}
    public function dead(): void {} // error: Unused Symfony\MyCronTaskWithPositionalMethod::dead
}

enum SchedulerReportType {
    case Daily;
    case Weekly;
}

#[AsCronTask('0 0 * * *', arguments: [SchedulerReportType::Daily], method: 'report')]
class EnumArgumentCronTask {
    public function report(SchedulerReportType $type): void {}
    public function dead(): void {} // error: Unused Symfony\EnumArgumentCronTask::dead
}

#[AsPeriodicTask(frequency: 60, arguments: ['type' => SchedulerReportType::Weekly])]
class EnumArgumentPeriodicTask {
    public function __invoke(SchedulerReportType $type): void {}
    public function dead(): void {} // error: Unused Symfony\EnumArgumentPeriodicTask::dead
}

// Two declarations of one class name, each method belongs to its own declaration
if (rand(0, 1) === 1) {
    #[AsCronTask('* * * * *', method: 'runFirst')]
    class ConditionalCronTask {
        public function runFirst(): void {}
    }
} else {
    #[AsCronTask('* * * * *', method: 'runSecond')]
    class ConditionalCronTask {
        public function runSecond(): void {}
    }
}
