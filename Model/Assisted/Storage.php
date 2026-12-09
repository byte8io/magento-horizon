<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model\Assisted;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * The two small tables behind "Add to basket" in the chat: what was added
 * from the assistant's button, and the orders that came out of those
 * baskets. Neither holds customer data.
 */
class Storage
{
    private const TABLE_ADD = 'byte8_horizon_assisted_add';
    private const TABLE_ORDER = 'byte8_horizon_assisted_order';
    private const TABLE_LINK = 'byte8_horizon_cart_link';

    /** Added with the button in the assistant chat. */
    public const SOURCE_CHAT = 'chat';
    /** Added by opening a basket link an outside agent built. */
    public const SOURCE_AGENT = 'agent';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    public function recordAdd(
        int $quoteId,
        int $storeId,
        ?string $conversationId,
        string $sku,
        int $productId,
        float $qty,
        string $source = self::SOURCE_CHAT
    ): void {
        $this->connection()->insert($this->resource->getTableName(self::TABLE_ADD), [
            'quote_id' => $quoteId,
            'store_id' => $storeId,
            'conversation_id' => $conversationId,
            'sku' => mb_substr($sku, 0, 64),
            'product_id' => $productId,
            'qty' => $qty,
            'source' => $source === self::SOURCE_AGENT ? self::SOURCE_AGENT : self::SOURCE_CHAT,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>> oldest first
     */
    public function addsForQuote(int $quoteId): array
    {
        $connection = $this->connection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE_ADD))
            ->where('quote_id = ?', $quoteId)
            ->order('add_id ASC');

        return $connection->fetchAll($select);
    }

    /**
     * A guest basket was merged into the customer's on login.
     */
    public function moveQuote(int $fromQuoteId, int $toQuoteId): void
    {
        $this->connection()->update(
            $this->resource->getTableName(self::TABLE_ADD),
            ['quote_id' => $toQuoteId],
            ['quote_id = ?' => $fromQuoteId]
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function queueOrder(int $orderId, int $storeId, array $payload): void
    {
        $this->connection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE_ORDER),
            [
                'order_id' => $orderId,
                'store_id' => $storeId,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],
            ['store_id']
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pendingAdds(int $limit): array
    {
        return $this->pending(self::TABLE_ADD, 'add_id', $limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pendingOrders(int $limit): array
    {
        return $this->pending(self::TABLE_ORDER, 'order_id', $limit);
    }

    /**
     * @param int[] $ids
     */
    public function markAddsReported(array $ids): void
    {
        $this->mark(self::TABLE_ADD, 'add_id', $ids);
    }

    /**
     * @param int[] $ids
     */
    public function markOrdersReported(array $ids): void
    {
        $this->mark(self::TABLE_ORDER, 'order_id', $ids);
    }

    /**
     * Keep a basket an outside agent put together until a shopper opens it.
     *
     * @param array<int, array<string, mixed>> $lines
     */
    public function createLink(string $token, int $storeId, array $lines, int $expiresAt): void
    {
        $this->connection()->insert($this->resource->getTableName(self::TABLE_LINK), [
            'token' => $token,
            'store_id' => $storeId,
            'line_items' => json_encode($lines, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'expires_at' => gmdate('Y-m-d H:i:s', $expiresAt),
        ]);
    }

    /**
     * @return array<string, mixed>|null the link row, or null when unknown or expired
     */
    public function loadLink(string $token): ?array
    {
        $connection = $this->connection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE_LINK))
            ->where('token = ?', $token)
            ->where('expires_at > ?', gmdate('Y-m-d H:i:s'));
        $row = $connection->fetchRow($select);

        return $row ?: null;
    }

    public function markLinkOpened(int $linkId): void
    {
        $this->connection()->update(
            $this->resource->getTableName(self::TABLE_LINK),
            ['opened_at' => gmdate('Y-m-d H:i:s')],
            ['link_id = ?' => $linkId, 'opened_at IS NULL']
        );
    }

    /**
     * Drop rows older than $days: reported ones are with the gateway, and a
     * basket that old will not turn into an attributable order.
     */
    public function prune(int $days): void
    {
        $connection = $this->connection();
        $cutoff = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        foreach ([self::TABLE_ADD, self::TABLE_ORDER] as $table) {
            $connection->delete($this->resource->getTableName($table), ['created_at < ?' => $cutoff]);
        }
        $connection->delete(
            $this->resource->getTableName(self::TABLE_LINK),
            ['expires_at < ?' => gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pending(string $table, string $idColumn, int $limit): array
    {
        $connection = $this->connection();
        $select = $connection->select()
            ->from($this->resource->getTableName($table))
            ->where('reported = ?', 0)
            ->order($idColumn . ' ASC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    /**
     * @param int[] $ids
     */
    private function mark(string $table, string $idColumn, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $this->connection()->update(
            $this->resource->getTableName($table),
            ['reported' => 1],
            [$idColumn . ' IN (?)' => array_map('intval', $ids)]
        );
    }

    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }
}
