<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model\Assisted;

use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * A basket an outside AI agent puts together for a shopper.
 *
 * The agent never touches a real basket. It sends the lines it wants; they
 * are checked here against the catalogue (product on sale, options valid, in
 * stock) and stored under a random token. The shopper gets a link, and only
 * when they open it are the products added, to their own basket and with the
 * store's usual stock and price rules (Controller\Cart\Open).
 */
class CartLink
{
    public const MAX_LINES = 20;
    private const LIFETIME_SECONDS = 7 * 86400;

    public function __construct(
        private readonly CartService $cartService,
        private readonly Storage $storage,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param array<int, mixed> $items each: sku, qty (optional), options (optional, code => label)
     * @return array<string, mixed> `ok` with the link and its lines, or `ok: false` with one problem per rejected line
     */
    public function create(array $items): array
    {
        $store = $this->storeManager->getStore();
        $lines = [];
        $problems = [];

        foreach (array_values($items) as $index => $item) {
            $sku = is_array($item) ? trim((string) ($item['sku'] ?? '')) : '';
            if ($sku === '' || strlen($sku) > 64) {
                $problems[] = ['line' => $index + 1, 'sku' => $sku, 'message' => 'A line needs a SKU.'];
                continue;
            }
            $options = [];
            if (isset($item['options']) && is_array($item['options'])) {
                foreach ($item['options'] as $code => $label) {
                    if (is_scalar($label)) {
                        $options[(string) $code] = (string) $label;
                    }
                }
            }
            try {
                $lines[] = $this->cartService->describeLine($sku, (float) ($item['qty'] ?? 1), $options);
            } catch (LocalizedException $e) {
                $problems[] = ['line' => $index + 1, 'sku' => $sku, 'message' => $e->getMessage()];
            }
        }

        if ($problems !== [] || $lines === []) {
            return ['ok' => false, 'problems' => $problems];
        }

        $token = bin2hex(random_bytes(16));
        $expiresAt = time() + self::LIFETIME_SECONDS;
        $this->storage->createLink(
            $token,
            (int) $store->getId(),
            array_map(
                static fn (array $line): array => [
                    'sku' => $line['sku'],
                    'qty' => $line['qty'],
                    'options' => $line['options'],
                ],
                $lines
            ),
            $expiresAt
        );

        return [
            'ok' => true,
            'url' => $store->getUrl('horizon/cart/open', ['t' => $token, '_nosid' => true]),
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expiresAt),
            'currency' => (string) $store->getCurrentCurrencyCode(),
            'subtotal' => round(array_sum(array_column($lines, 'row_total')), 2),
            // An empty PHP array would be sent as a JSON list; options are
            // always a map.
            'lines' => array_map(
                static fn (array $line): array => ['options' => (object) $line['options']] + $line,
                $lines
            ),
        ];
    }
}
