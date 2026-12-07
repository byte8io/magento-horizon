<?php

declare(strict_types=1);

namespace Byte8\Horizon\Cron;

use Byte8\Horizon\Model\Assisted\Reporter;
use Byte8\Horizon\Model\Config;

/**
 * Every five minutes: report products added to a basket from the assistant
 * and the orders that followed to the Horizon gateway.
 */
class ReportAssistedSales
{
    public function __construct(
        private readonly Config $config,
        private readonly Reporter $reporter
    ) {
    }

    public function execute(): void
    {
        if (!$this->config->isEnabledInAnyStore()) {
            return;
        }
        $this->reporter->run();
    }
}
