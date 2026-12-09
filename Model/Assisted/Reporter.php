<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model\Assisted;

use Byte8\Horizon\Model\Config;
use Magento\Framework\HTTP\Client\CurlFactory;
use Psr\Log\LoggerInterface;

/**
 * Sends what "Add to basket" in the chat led to — adds and orders — to the
 * Horizon gateway, per store view, with that view's own gateway key.
 *
 * Payload of POST {gateway}/webhooks/assistant-sales:
 *   { "adds":   [{ "id", "conversation_id", "sku", "qty", "added_at" }],
 *     "orders": [{ "order_number", "conversation_id", "currency",
 *                  "order_total", "assisted_total", "items", "placed_at" }] }
 *
 * A row is marked reported only after the gateway answered 2xx, so a failed
 * run is simply retried by the next one. The gateway ignores repeats.
 */
class Reporter
{
    private const BATCH = 200;
    private const TIMEOUT_SECONDS = 10;
    private const KEEP_DAYS = 60;

    public function __construct(
        private readonly Storage $storage,
        private readonly Config $config,
        private readonly CurlFactory $curlFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    public function run(): void
    {
        $byStore = [];
        foreach ($this->storage->pendingAdds(self::BATCH) as $row) {
            $byStore[(int) $row['store_id']]['adds'][] = $row;
        }
        foreach ($this->storage->pendingOrders(self::BATCH) as $row) {
            $byStore[(int) $row['store_id']]['orders'][] = $row;
        }

        foreach ($byStore as $storeId => $rows) {
            $this->send($storeId, $rows['adds'] ?? [], $rows['orders'] ?? []);
        }

        $this->storage->prune(self::KEEP_DAYS);
    }

    /**
     * @param array<int, array<string, mixed>> $adds
     * @param array<int, array<string, mixed>> $orders
     */
    private function send(int $storeId, array $adds, array $orders): void
    {
        $gatewayUrl = $this->config->getGatewayUrl($storeId);
        $apiKey = $this->config->getApiKey($storeId);
        if (!$this->config->isEnabled($storeId) || empty($gatewayUrl) || empty($apiKey)) {
            return;
        }

        $payload = ['adds' => [], 'orders' => []];
        foreach ($adds as $row) {
            $payload['adds'][] = [
                'id' => (string) $row['add_id'],
                'conversation_id' => $row['conversation_id'] ?: null,
                'sku' => (string) $row['sku'],
                'qty' => (float) $row['qty'],
                'source' => (string) ($row['source'] ?? Storage::SOURCE_CHAT),
                'added_at' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($row['created_at'] . ' UTC')),
            ];
        }
        foreach ($orders as $row) {
            $order = json_decode((string) $row['payload'], true);
            if (is_array($order)) {
                $payload['orders'][] = $order;
            }
        }

        try {
            $curl = $this->curlFactory->create();
            $curl->setOption(CURLOPT_TIMEOUT, self::TIMEOUT_SECONDS);
            $curl->setOption(CURLOPT_CONNECTTIMEOUT, self::TIMEOUT_SECONDS);
            $curl->setHeaders([
                'Content-Type' => 'application/json',
                'X-Horizon-Key' => $apiKey,
            ]);
            $curl->post(rtrim($gatewayUrl, '/') . '/webhooks/assistant-sales', json_encode($payload));
            $status = $curl->getStatus();
        } catch (\Throwable $e) {
            $this->logger->warning('Horizon: assisted sales report failed: ' . $e->getMessage());

            return;
        }

        if ($status < 200 || $status >= 300) {
            $this->logger->warning(sprintf('Horizon: assisted sales report returned HTTP %d', $status));

            return;
        }

        $this->storage->markAddsReported(array_map(static fn (array $r): int => (int) $r['add_id'], $adds));
        $this->storage->markOrdersReported(array_map(static fn (array $r): int => (int) $r['order_id'], $orders));
    }
}
