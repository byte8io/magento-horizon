<?php

declare(strict_types=1);

namespace Byte8\Horizon\Observer;

use Byte8\Horizon\Model\Assisted\Storage;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * When an order is placed from a basket that holds a product added with the
 * assistant's "Add to basket" button, queue a line for the Horizon dashboard:
 * order number, totals and the assisted items. No customer data, and nothing
 * is sent from here: cron delivers the queue, so checkout never waits on the
 * gateway.
 */
class AssistedOrderObserver implements ObserverInterface
{
    public function __construct(
        private readonly Storage $storage,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        try {
            $orders = $observer->getEvent()->getOrders() ?: [$observer->getEvent()->getOrder()];
            foreach ($orders as $order) {
                if ($order instanceof Order && $order->getId()) {
                    $this->queue($order);
                }
            }
        } catch (\Throwable $e) {
            // Never in the way of an order.
            $this->logger->warning('Horizon: could not note an assisted order: ' . $e->getMessage());
        }
    }

    private function queue(Order $order): void
    {
        $adds = $this->storage->addsForQuote((int) $order->getQuoteId());
        if ($adds === []) {
            return;
        }

        $assistedProductIds = [];
        $conversationId = null;
        $sources = [];
        foreach ($adds as $add) {
            $assistedProductIds[(int) $add['product_id']] = true;
            $sources[(string) ($add['source'] ?? Storage::SOURCE_CHAT)] = true;
            if (!empty($add['conversation_id'])) {
                $conversationId = (string) $add['conversation_id'];
            }
        }

        $items = [];
        $assistedTotal = 0.0;
        foreach ($order->getAllVisibleItems() as $item) {
            if (!isset($assistedProductIds[(int) $item->getProductId()])) {
                continue;
            }
            $rowTotal = round(
                (float) $item->getRowTotalInclTax() - (float) $item->getDiscountAmount(),
                2
            );
            $assistedTotal += $rowTotal;
            $items[] = [
                'sku' => (string) $item->getSku(),
                'name' => (string) $item->getName(),
                'qty' => (float) $item->getQtyOrdered(),
                'row_total' => $rowTotal,
            ];
        }
        // The shopper removed the assisted product again before ordering.
        if ($items === []) {
            return;
        }

        $this->storage->queueOrder((int) $order->getId(), (int) $order->getStoreId(), [
            'order_number' => (string) $order->getIncrementId(),
            'conversation_id' => $conversationId,
            // chat, agent, or mixed when the basket had products from both.
            'source' => count($sources) === 1 ? (string) array_key_first($sources) : 'mixed',
            'currency' => (string) $order->getOrderCurrencyCode(),
            'order_total' => round((float) $order->getGrandTotal(), 2),
            'assisted_total' => round($assistedTotal, 2),
            'items' => $items,
            'placed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }
}
