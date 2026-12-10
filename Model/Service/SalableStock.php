<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model\Service;

use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Whether a product can be bought, and how many, as the storefront sees it.
 *
 * One answer for search, product details and the stock check. With Magento
 * inventory (MSI) the figure comes from the stock assigned to the store's
 * website and already has open orders taken off, so it matches the product
 * page: the old stock item only mirrors the default source, and source
 * quantities ignore what is reserved. Without MSI the old stock item is read.
 */
class SalableStock
{
    /** @var array<string, int> website code => stock id */
    private array $stockIds = [];

    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly StoreManagerInterface $storeManager,
        private readonly StockRegistryInterface $stockRegistry
    ) {
    }

    /**
     * @param int|null $storeId Store view; the current one when null
     * @return array{in_stock: bool, qty: float|null} qty is null when there is no single figure
     *                                                (configurable, bundle, stock not managed)
     */
    public function forSku(string $sku, ?int $storeId = null): array
    {
        if ($this->moduleManager->isEnabled('Magento_InventorySalesApi')) {
            try {
                return $this->fromInventory($sku, $storeId);
            } catch (\Throwable $e) {
                // fall through to the old stock item
            }
        }

        return $this->fromStockItem($sku);
    }

    /**
     * @return array{in_stock: bool, qty: float|null}
     */
    private function fromInventory(string $sku, ?int $storeId): array
    {
        $stockId = $this->stockId($storeId);
        // Resolved by name: these interfaces do not exist on a store without MSI.
        // AreProductsSalable is the check behind the product page's "In stock",
        // so modules that change it there (pre-order, backorder rules) apply here too.
        $inStock = false;
        $results = $this->objectManager
            ->get(\Magento\InventorySalesApi\Api\AreProductsSalableInterface::class)
            ->execute([$sku], $stockId);
        foreach ($results as $result) {
            $inStock = (bool) $result->isSalable();
        }

        $qty = null;
        try {
            $qty = (float) $this->objectManager
                ->get(\Magento\InventorySalesApi\Api\GetProductSalableQtyInterface::class)
                ->execute($sku, $stockId);
        } catch (\Throwable $e) {
            // configurable, bundle and grouped products have no quantity of their own
        }

        // Orderable with nothing left to count (backorder, pre-order): there is
        // no honest number to quote, and "0 available" would read as sold out.
        if ($inStock && $qty !== null && $qty <= 0) {
            $qty = null;
        }

        return ['in_stock' => $inStock, 'qty' => $qty];
    }

    private function stockId(?int $storeId): int
    {
        $websiteCode = (string) $this->storeManager->getStore($storeId)->getWebsite()->getCode();
        if (!isset($this->stockIds[$websiteCode])) {
            $this->stockIds[$websiteCode] = (int) $this->objectManager
                ->get(\Magento\InventorySalesApi\Api\StockResolverInterface::class)
                ->execute('website', $websiteCode)
                ->getStockId();
        }

        return $this->stockIds[$websiteCode];
    }

    /**
     * @return array{in_stock: bool, qty: float|null}
     */
    private function fromStockItem(string $sku): array
    {
        try {
            $stockItem = $this->stockRegistry->getStockItemBySku($sku);

            return [
                'in_stock' => (bool) $stockItem->getIsInStock(),
                'qty' => $stockItem->getManageStock() ? (float) $stockItem->getQty() : null,
            ];
        } catch (\Throwable $e) {
            // no stock item (unknown SKU)
            return ['in_stock' => false, 'qty' => null];
        }
    }
}
