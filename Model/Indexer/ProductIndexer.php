<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model\Indexer;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Visibility;
use Byte8\Horizon\Model\Catalog\AttributeTextResolver;
use Byte8\Horizon\Model\Catalog\CompositeResolver;
use Byte8\Horizon\Model\Review\SummaryProvider;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Byte8\Horizon\Model\Sales\SoldSummaryProvider;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Byte8\Horizon\Model\Service\SalableStock;
use Byte8\Horizon\Model\Config;
use Magento\Framework\App\Area;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class ProductIndexer
{
    private const TABLE = 'byte8_horizon_product_index';
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly SalableStock $salableStock,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger,
        private readonly SummaryProvider $reviewSummary,
        private readonly SoldSummaryProvider $soldSummary,
        private readonly CompositeResolver $compositeResolver,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly AttributeTextResolver $attributeTextResolver,
        private readonly Config $config,
        private readonly Emulation $emulation
    ) {
    }

    /**
     * Full reindex: rebuild the entire flat index, one set of rows per store
     * view Horizon serves.
     *
     * The table is not emptied first. Every row is written over the one it
     * replaces and stamped with the time this run started; rows left with an
     * older stamp (products since disabled or deleted, store views no longer
     * served) are removed at the end. Search therefore keeps answering from
     * the previous rows while a rebuild runs, and a rebuild that fails leaves
     * them in place.
     *
     * Normally invoked through the framework (`indexer:reindex byte8_horizon_product`
     * → {@see \Byte8\Horizon\Model\Indexer\Product\Action::executeFull()}).
     */
    public function reindexAll(): int
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName(self::TABLE);

        // The database's clock, as `updated_at` of rows written by a partial
        // reindex during this run comes from it too.
        $startedAt = (string) $connection->fetchOne('SELECT NOW()');

        $ratings = $this->reviewSummary->forAllProducts();
        $sold = $this->soldSummary->forAllProducts();
        $count = 0;

        $storeIds = $this->storeIds();
        foreach ($storeIds as $storeId) {
            $count += $this->indexStore($storeId, null, $ratings, $sold, $startedAt);
        }

        $connection->delete($table, ['updated_at < ?' => $startedAt]);
        if ($storeIds !== []) {
            $connection->delete($table, ['store_id NOT IN (?)' => $storeIds]);
        }

        $this->logger->info("Horizon: reindexed {$count} products");
        return $count;
    }

    /**
     * Partial reindex by SKU. Resolves each SKU to its product_id via
     * catalog_product_entity, calls reindexByIds, and returns the resolved IDs
     * so the caller can pass them to the webhook Notifier.
     *
     * SKUs that don't resolve are silently dropped.
     *
     * @param string[] $skus
     * @return int[]
     */
    public function reindexBySkus(array $skus): array
    {
        $productIds = $this->resolveProductIds($skus);
        $this->reindexByIds($productIds);
        return $productIds;
    }

    /**
     * Resolve SKUs to product IDs via catalog_product_entity. Unknown SKUs are dropped.
     *
     * @param string[] $skus
     * @return int[]
     */
    public function resolveProductIds(array $skus): array
    {
        $skus = array_values(array_unique(array_filter($skus, 'strlen')));
        if (empty($skus)) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName('catalog_product_entity'), ['entity_id'])
            ->where('sku IN (?)', $skus);

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * Partial reindex: update specific product IDs in every indexed store
     * view. Products that no longer exist or are disabled lose their rows, so
     * this doubles as the delete path.
     */
    public function reindexByIds(array $productIds): void
    {
        if (empty($productIds)) {
            return;
        }

        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName(self::TABLE);

        // Delete existing rows for these products
        $connection->delete($table, ['product_id IN (?)' => $productIds]);

        $ratings = $this->reviewSummary->forProductIds($productIds);
        $sold = $this->soldSummary->forProductIds($productIds);

        foreach ($this->storeIds() as $storeId) {
            $this->indexStore($storeId, $productIds, $ratings, $sold);
        }
    }

    /**
     * Store views to index: those with Horizon enabled, or the default view
     * when it is not enabled anywhere yet (so the index can be built before
     * the module is switched on).
     *
     * @return int[]
     */
    private function storeIds(): array
    {
        $storeIds = $this->config->getEnabledStoreIds();
        if ($storeIds === []) {
            $default = $this->storeManager->getDefaultStoreView();
            $storeIds = $default ? [(int) $default->getId()] : [];
        }
        return $storeIds;
    }

    /**
     * Build the rows of one store view. The view is emulated so names, URL
     * keys, option labels, category names and website prices come out the way
     * a shopper on that view sees them.
     *
     * @param int[]|null $productIds null = every product of the view's website
     * @param array<int, array{avg: float|null, count: int}> $ratings
     * @param array<int, float> $sold
     * @param string|null $stamp `updated_at` for every row written (a full reindex's start time)
     */
    private function indexStore(
        int $storeId,
        ?array $productIds,
        array $ratings,
        array $sold,
        ?string $stamp = null
    ): int {
        $count = 0;

        $leaveStore = $this->enterStore($storeId);
        try {
            $collection = $this->productCollectionFactory->create();
            $collection->setStoreId($storeId);
            $collection->addStoreFilter($storeId);
            $collection->addAttributeToSelect(array_merge([
                'name', 'sku', 'short_description', 'description', 'price', 'special_price',
                'url_key', 'image', 'visibility', 'status', 'type_id',
            ], $this->attributeTextResolver->selectableCodes()));
            if ($productIds !== null) {
                $collection->addIdFilter($productIds);
            }
            $collection->addAttributeToFilter('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED);

            $currency = $this->storeManager->getStore($storeId)->getBaseCurrencyCode();
            $categoryNames = $this->categoryNames();
            $batch = [];

            foreach ($collection as $product) {
                $row = ['store_id' => $storeId] + $this->buildRow(
                    $product,
                    $currency,
                    $ratings[(int) $product->getId()] ?? null,
                    $sold[(int) $product->getId()] ?? 0.0,
                    $categoryNames
                );
                if ($stamp !== null) {
                    $row['updated_at'] = $stamp;
                }
                $batch[] = $row;
                $count++;

                if (count($batch) >= self::BATCH_SIZE) {
                    $this->writeBatch($storeId, $batch);
                    $batch = [];
                }
            }

            if (!empty($batch)) {
                $this->writeBatch($storeId, $batch);
            }
        } finally {
            $leaveStore();
        }

        return $count;
    }

    /**
     * Write one batch of a store view's rows over whatever is there.
     *
     * A full and a partial reindex can run at the same time (the indexer cron
     * drains the changelog every minute), so a row for the same product may
     * already exist: a plain INSERT then fails with "Duplicate entry" and
     * aborts the whole rebuild. Rows that hold one of these products or one of
     * these SKUs are removed first (a SKU can have moved to another product),
     * in the same transaction, so a reader never sees the gap.
     *
     * @param array<int, array<string, mixed>> $batch
     */
    private function writeBatch(int $storeId, array $batch): void
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName(self::TABLE);

        $connection->beginTransaction();
        try {
            $connection->delete($table, [
                'store_id = ?' => $storeId,
                '(' . $connection->quoteInto('product_id IN (?)', array_column($batch, 'product_id'))
                    . ' OR ' . $connection->quoteInto('sku IN (?)', array_column($batch, 'sku')) . ')',
            ]);
            $connection->insertOnDuplicate($table, $batch);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Switch to a store view and return the callable that switches back.
     *
     * Full emulation also loads the view's theme translations, which cannot be
     * resolved while `setup:upgrade` runs (a reindex triggered from a module's
     * recurring setup script fails with "Required parameter 'theme_dir' was not
     * passed"), and it needs an area code, which a console command may not
     * have set. In those cases only the current store is switched, which is
     * what the row data depends on.
     */
    private function enterStore(int $storeId): callable
    {
        try {
            $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);

            return function (): void {
                $this->emulation->stopEnvironmentEmulation();
            };
        } catch (\Throwable $e) {
            try {
                $this->emulation->stopEnvironmentEmulation();
            } catch (\Throwable $ignored) {
                // the emulation failed before it had anything to restore
            }
        }

        $previous = (int) $this->storeManager->getStore()->getId();
        $this->storeManager->setCurrentStore($storeId);

        return function () use ($previous): void {
            $this->storeManager->setCurrentStore($previous);
        };
    }

    /**
     * @param array{avg: float|null, count: int}|null $rating Approved-review summary for this product
     * @param float $soldQty Units sold in the last SoldSummaryProvider::WINDOW_DAYS days
     * @param array<int, string> $categoryNames category id => name, for the full-text column
     */
    private function buildRow(
        \Magento\Catalog\Model\Product $product,
        string $currency,
        ?array $rating,
        float $soldQty = 0.0,
        array $categoryNames = []
    ): array {
        // Stock info
        // As the storefront of the store view being indexed sees it.
        $stock = $this->salableStock->forSku((string) $product->getSku());
        $isInStock = $stock['in_stock'];
        $qty = $stock['qty'] ?? 0.0;

        // Categories
        $categoryIds = $product->getCategoryIds();

        // Filterable attributes (colour, size, brand…) — only those this catalogue has
        $attributes = $this->attributeTextResolver->resolve($product);

        $composite = $this->compositeResolver->resolve($product);

        // Full-text helper: words a shopper uses that aren't in the name —
        // "men", "tees", "blue", "M" — live in categories and variants.
        $searchWords = [];
        foreach ($categoryIds as $categoryId) {
            if (isset($categoryNames[(int) $categoryId])) {
                $searchWords[] = $categoryNames[(int) $categoryId];
            }
        }
        foreach ($composite['options'] as $option) {
            $searchWords[] = $option['label'];
            $searchWords = array_merge($searchWords, $option['values']);
        }
        foreach ($attributes as $attribute) {
            $searchWords[] = $attribute['value'];
        }
        $searchText = trim(implode(' ', array_unique(array_filter($searchWords))));

        return [
            'product_id' => (int) $product->getId(),
            'sku' => $product->getSku(),
            'name' => $product->getName(),
            'short_description' => $product->getShortDescription(),
            'description' => $product->getDescription(),
            'product_type' => $product->getTypeId(),
            'price' => $composite['price'],
            'special_price' => $composite['special_price'],
            'currency_code' => $currency,
            'is_in_stock' => $isInStock ? 1 : 0,
            'qty' => $qty,
            'url_path' => $product->getUrlKey(),
            'main_image_url' => $product->getImage() && $product->getImage() !== 'no_selection'
                ? $product->getImage()
                : null,
            'category_ids_json' => !empty($categoryIds) ? json_encode(array_map('intval', $categoryIds)) : null,
            'attributes_json' => !empty($attributes) ? json_encode($attributes) : null,
            'search_text' => $searchText !== '' ? $searchText : null,
            'options_json' => $composite['options'] !== [] ? json_encode($composite['options']) : null,
            'visibility' => (int) $product->getVisibility(),
            'status' => (int) $product->getStatus(),
            'rating_avg' => $rating['avg'] ?? null,
            'review_count' => $rating['count'] ?? 0,
            'sold_qty' => $soldQty,
        ];
    }

    /**
     * @return array<int, string> category id => store-scoped name (root/default categories excluded)
     */
    private function categoryNames(): array
    {
        try {
            $collection = $this->categoryCollectionFactory->create();
            $collection->setStoreId((int) $this->storeManager->getStore()->getId());
            $collection->addAttributeToSelect('name');
            $collection->addFieldToFilter('level', ['gteq' => 2]);
            $names = [];
            $paths = [];
            foreach ($collection as $category) {
                $name = trim((string) $category->getName());
                if ($name !== '') {
                    $names[(int) $category->getId()] = $name;
                    $paths[(int) $category->getId()] = (string) $category->getPath();
                }
            }
            // Products are usually assigned to leaf categories only ("Tees"), but
            // shoppers search by the ancestors ("men", "tops"), so each entry is
            // the full breadcrumb: "Men Tops Tees".
            $breadcrumbs = [];
            foreach ($paths as $id => $path) {
                $parts = [];
                foreach (explode('/', $path) as $ancestorId) {
                    if (isset($names[(int) $ancestorId])) {
                        $parts[] = $names[(int) $ancestorId];
                    }
                }
                $breadcrumbs[$id] = implode(' ', array_unique($parts));
            }
            return $breadcrumbs;
        } catch (\Throwable $e) {
            $this->logger->warning('Horizon: category names unavailable for search text: ' . $e->getMessage());
            return [];
        }
    }
}
