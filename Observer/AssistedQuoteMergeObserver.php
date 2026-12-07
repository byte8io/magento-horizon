<?php

declare(strict_types=1);

namespace Byte8\Horizon\Observer;

use Byte8\Horizon\Model\Assisted\Storage;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

/**
 * A guest who used "Add to basket" in the chat and then signs in: their
 * basket is merged into the account's, so the assisted adds follow it.
 */
class AssistedQuoteMergeObserver implements ObserverInterface
{
    public function __construct(
        private readonly Storage $storage,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        try {
            $target = $observer->getEvent()->getQuote();
            $source = $observer->getEvent()->getSource();
            if ($target && $source && $source->getId() && $target->getId()
                && (int) $source->getId() !== (int) $target->getId()
            ) {
                $this->storage->moveQuote((int) $source->getId(), (int) $target->getId());
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Horizon: could not carry assisted adds over a basket merge: ' . $e->getMessage());
        }
    }
}
