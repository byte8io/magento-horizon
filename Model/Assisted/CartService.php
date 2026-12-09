<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model\Assisted;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Checkout\Model\Cart;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable as ConfigurableResource;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Adds one product to the shopper's own basket, for the assistant's
 * "Add to basket" button and for basket links built by outside agents, and
 * notes where it came from.
 *
 * Goes through the storefront cart model, so stock, minimum and maximum
 * quantities, price rules and every observer on a normal add apply.
 */
class CartService
{
    public const MAX_QTY = 99;

    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly Cart $cart,
        private readonly ConfigurableResource $configurableResource,
        private readonly Storage $storage,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param array<string, string> $options option code => chosen label, for products with options
     * @return Product the product that was added (the parent for a product with options)
     * @throws LocalizedException with a message the shopper can read
     */
    public function add(
        string $sku,
        float $qty,
        array $options,
        ?string $conversationId,
        string $source = Storage::SOURCE_CHAT
    ): Product {
        $storeId = (int) $this->storeManager->getStore()->getId();
        [$product, $buyRequest] = $this->prepare($sku, $qty, $options, $storeId);
        $qty = (float) $buyRequest['qty'];

        $this->cart->addProduct($product, new DataObject($buyRequest));
        $this->cart->save();

        $quoteId = (int) $this->cart->getQuote()->getId();
        if ($quoteId > 0) {
            try {
                $this->storage->recordAdd(
                    $quoteId,
                    $storeId,
                    $conversationId,
                    (string) $product->getSku(),
                    (int) $product->getId(),
                    $qty,
                    $source
                );
            } catch (\Throwable $e) {
                // The product is in the basket; only the count in the
                // dashboard is lost.
                $this->logger->warning('Horizon: could not note an assisted add: ' . $e->getMessage());
            }
        }

        return $product;
    }

    /**
     * What one line would be if it were added now, without touching any
     * basket: for a basket link built by an outside agent.
     *
     * @param array<string, string> $options option code => chosen label
     * @return array{sku: string, name: string, qty: float, unit_price: float, row_total: float, options: array<string, string>}
     * @throws LocalizedException when the line cannot be bought as described
     */
    public function describeLine(string $sku, float $qty, array $options): array
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        [$product, $buyRequest] = $this->prepare($sku, $qty, $options, $storeId);
        $qty = (float) $buyRequest['qty'];

        $sold = $product;
        $chosen = [];
        if ($product->getTypeId() === Configurable::TYPE_CODE) {
            /** @var Configurable $type */
            $type = $product->getTypeInstance();
            $variant = $type->getProductByAttributes($buyRequest['super_attribute'], $product);
            if ($variant === null || !$variant->getId()) {
                throw new LocalizedException(__('This combination of options is not available.'));
            }
            try {
                /** @var Product $sold */
                $sold = $this->productRepository->getById((int) $variant->getId(), false, $storeId);
            } catch (NoSuchEntityException $e) {
                throw new LocalizedException(__('This combination of options is not available.'));
            }
            foreach ($this->configurableAttributes($product) as $attribute) {
                $optionId = $buyRequest['super_attribute'][(int) $attribute->getAttributeId()] ?? null;
                $chosen[(string) $attribute->getAttributeCode()] =
                    (string) $attribute->getSource()->getOptionText($optionId);
            }
        }
        if (!$product->isSalable() || !$sold->isSalable()) {
            throw new LocalizedException(__('This product is out of stock.'));
        }

        $unitPrice = round((float) $sold->getFinalPrice($qty), 2);

        return [
            'sku' => (string) $product->getSku(),
            'name' => (string) $product->getName(),
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'row_total' => round($unitPrice * $qty, 2),
            'options' => $chosen,
        ];
    }

    /**
     * Resolve what the storefront would add for this SKU and these options.
     *
     * @param array<string, string> $options
     * @return array{0: Product, 1: array<string, mixed>} product to add and its buy request
     * @throws LocalizedException with a message the shopper can read
     */
    private function prepare(string $sku, float $qty, array $options, int $storeId): array
    {
        $qty = max(1.0, min((float) self::MAX_QTY, $qty));

        $product = $this->load($sku, $storeId);
        $buyRequest = ['qty' => $qty];

        if ($product->getTypeId() === Configurable::TYPE_CODE) {
            $buyRequest['super_attribute'] = $this->superAttributeFromLabels($product, $options);
        } elseif (in_array($product->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true)) {
            // A variant that is only sold through its parent goes in as the
            // parent with this variant's options, the way the product page
            // would add it.
            if ((int) $product->getVisibility() === Visibility::VISIBILITY_NOT_VISIBLE) {
                $parent = $this->parentOf($product, $storeId);
                if ($parent !== null) {
                    $buyRequest['super_attribute'] = $this->superAttributeFromVariant($parent, $product);
                    $product = $parent;
                }
            }
            if ($product->getTypeId() !== Configurable::TYPE_CODE && $product->getRequiredOptions()) {
                throw new LocalizedException(__('Please choose the options for this product on its page.'));
            }
        } else {
            throw new LocalizedException(__('Please choose the options for this product on its page.'));
        }

        $buyRequest['product'] = (int) $product->getId();

        return [$product, $buyRequest];
    }

    public function getCart(): Cart
    {
        return $this->cart;
    }

    private function load(string $sku, int $storeId): Product
    {
        try {
            /** @var Product $product */
            $product = $this->productRepository->get($sku, false, $storeId, true);
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('This product is no longer available.'));
        }
        if ((int) $product->getStatus() !== Status::STATUS_ENABLED
            || !in_array((int) $this->storeManager->getStore()->getWebsiteId(), $product->getWebsiteIds())
        ) {
            throw new LocalizedException(__('This product is no longer available.'));
        }

        return $product;
    }

    private function parentOf(ProductInterface $variant, int $storeId): ?Product
    {
        foreach ($this->configurableResource->getParentIdsByChild((int) $variant->getId()) as $parentId) {
            try {
                /** @var Product $parent */
                $parent = $this->productRepository->getById((int) $parentId, false, $storeId, true);
            } catch (NoSuchEntityException $e) {
                continue;
            }
            if ((int) $parent->getStatus() === Status::STATUS_ENABLED
                && (int) $parent->getVisibility() !== Visibility::VISIBILITY_NOT_VISIBLE
            ) {
                return $parent;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $options
     * @return array<int, int> attribute id => option id
     */
    private function superAttributeFromLabels(Product $product, array $options): array
    {
        $byCode = [];
        foreach ($options as $code => $label) {
            $byCode[strtolower(trim((string) $code))] = trim((string) $label);
        }

        $superAttribute = [];
        foreach ($this->configurableAttributes($product) as $attribute) {
            $code = strtolower((string) $attribute->getAttributeCode());
            $label = $byCode[$code] ?? '';
            $optionId = $label !== '' ? $attribute->getSource()->getOptionId($label) : null;
            if ($optionId === null || $optionId === '') {
                throw new LocalizedException(
                    __('Please choose %1 for this product on its page.', $attribute->getStoreLabel())
                );
            }
            $superAttribute[(int) $attribute->getAttributeId()] = (int) $optionId;
        }

        return $superAttribute;
    }

    /**
     * @return array<int, int> attribute id => option id
     */
    private function superAttributeFromVariant(Product $parent, Product $variant): array
    {
        $superAttribute = [];
        foreach ($this->configurableAttributes($parent) as $attribute) {
            $value = $variant->getData((string) $attribute->getAttributeCode());
            if ($value === null || $value === '') {
                throw new LocalizedException(__('Please choose the options for this product on its page.'));
            }
            $superAttribute[(int) $attribute->getAttributeId()] = (int) $value;
        }

        return $superAttribute;
    }

    /**
     * @return \Magento\Catalog\Model\ResourceModel\Eav\Attribute[]
     */
    private function configurableAttributes(Product $product): array
    {
        $attributes = [];
        /** @var Configurable $type */
        $type = $product->getTypeInstance();
        foreach ($type->getConfigurableAttributes($product) as $configurableAttribute) {
            $attribute = $configurableAttribute->getProductAttribute();
            if ($attribute !== null) {
                $attributes[] = $attribute;
            }
        }

        return $attributes;
    }
}
