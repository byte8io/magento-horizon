<?php

declare(strict_types=1);

namespace Byte8\Horizon\Plugin\Msi;

use Byte8\Horizon\Model\Config;
use Byte8\Horizon\Model\Indexer\Dispatcher;
use Byte8\Horizon\Model\Indexer\ProductIndexer;
use Magento\InventoryReservationsApi\Model\AppendReservationsInterface;
use Magento\InventoryReservationsApi\Model\ReservationInterface;

/**
 * After-plugin on MSI AppendReservations. An order, a cancellation or a refund
 * changes what can still be bought without touching a source item, so the
 * "in stock" flag in our flat index is refreshed here as well: otherwise the
 * last unit sold would stay "in stock" in search until something else changed.
 */
class ReservationsAppendPlugin
{
    public function __construct(
        private readonly Config $config,
        private readonly ProductIndexer $productIndexer,
        private readonly Dispatcher $indexerDispatcher
    ) {
    }

    /**
     * @param ReservationInterface[] $reservations
     */
    public function afterExecute(
        AppendReservationsInterface $subject,
        $result,
        array $reservations
    ) {
        if (!$this->config->isEnabledInAnyStore() || empty($reservations)) {
            return $result;
        }

        try {
            $skus = [];
            foreach ($reservations as $reservation) {
                $sku = (string) $reservation->getSku();
                if ($sku !== '') {
                    $skus[$sku] = $sku;
                }
            }
            if ($skus !== []) {
                // Reservations are keyed by SKU, so mview has no trigger on them.
                $this->indexerDispatcher->reindexIds(
                    $this->productIndexer->resolveProductIds(array_values($skus)),
                    false
                );
            }
        } catch (\Throwable $e) {
            // Never let the assistant's index break an order.
        }

        return $result;
    }
}
