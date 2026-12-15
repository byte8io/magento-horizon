<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model;

use Byte8\Horizon\Model\Config\Source\DeliveryDays;
use Byte8\Horizon\Model\Config\Source\EstimateFormat;
use Byte8\Horizon\Model\Config\Source\SearchVisibility;
use Byte8\Horizon\Model\Config\Source\WidgetPosition;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class Config
{
    private const XML_PATH_ENABLED = 'byte8_horizon/general/enabled';
    private const XML_PATH_API_KEY = 'byte8_horizon/general/api_key';
    private const XML_PATH_WRITE_API_KEY = 'byte8_horizon/general/write_api_key';
    private const XML_PATH_WRITE_SCOPES = 'byte8_horizon/general/write_scopes';
    private const XML_PATH_DIAGNOSTICS_API_KEY = 'byte8_horizon/general/diagnostics_api_key';
    private const XML_PATH_WRITE_PRODUCT_ATTRIBUTES = 'byte8_horizon/writes/product_attributes';
    private const XML_PATH_WRITE_MAX_PRICE_CHANGE = 'byte8_horizon/writes/max_price_change_pct';
    private const XML_PATH_WRITE_MAX_BULK_PRODUCTS = 'byte8_horizon/writes/max_bulk_products';
    private const XML_PATH_WRITE_SHIP_UNPAID = 'byte8_horizon/writes/ship_unpaid';
    private const XML_PATH_WRITE_CAPTURE_ONLINE = 'byte8_horizon/writes/capture_online';
    private const XML_PATH_WRITE_CUSTOMER_ATTRIBUTES = 'byte8_horizon/writes/customer_attributes';
    private const XML_PATH_PRODUCT_URL_SUFFIX = 'catalog/seo/product_url_suffix';
    private const XML_PATH_CATEGORY_URL_SUFFIX = 'catalog/seo/category_url_suffix';
    private const XML_PATH_GATEWAY_URL = 'byte8_horizon/general/gateway_url';
    private const XML_PATH_ASSISTANT_ENABLED = 'byte8_horizon/assistant/enabled';
    private const XML_PATH_KNOWLEDGE_PAGES = 'byte8_horizon/assistant/knowledge_pages';
    private const XML_PATH_ASSISTANT_GATE_COOKIE = 'byte8_horizon/assistant/gate_cookie';
    private const XML_PATH_ASSISTANT_GATE_COOKIE_VALUE = 'byte8_horizon/assistant/gate_cookie_value';
    private const XML_PATH_ASSISTANT_GATE_EVENT = 'byte8_horizon/assistant/gate_event';
    private const XML_PATH_ASSISTANT_POSITION = 'byte8_horizon/assistant/position';
    private const XML_PATH_ASSISTANT_OFFSET_BOTTOM = 'byte8_horizon/assistant/offset_bottom';
    private const XML_PATH_ASSISTANT_OFFSET_SIDE = 'byte8_horizon/assistant/offset_side';
    private const XML_PATH_ASSISTANT_CART_ENABLED = 'byte8_horizon/assistant/cart_enabled';
    private const XML_PATH_AGENT_CART_ENABLED = 'byte8_horizon/general/agent_cart_enabled';
    private const XML_PATH_SEARCH_VISIBILITY = 'byte8_horizon/general/search_visibility';
    public const WIDGET_DEFAULT_OFFSET = 24;
    private const WIDGET_MAX_OFFSET = 400;
    private const XML_PATH_DELIVERY_HANDLING_DAYS = 'byte8_horizon/delivery/handling_days';
    private const XML_PATH_DELIVERY_HANDLING_DAYS_MAX = 'byte8_horizon/delivery/handling_days_max';
    private const XML_PATH_DELIVERY_SLOW_ITEM_FORMAT = 'byte8_horizon/delivery/slow_item_format';
    private const XML_PATH_DELIVERY_BUSINESS_DAYS = 'byte8_horizon/delivery/business_days';
    private const XML_PATH_DELIVERY_ESTIMATE_FORMAT = 'byte8_horizon/delivery/estimate_format';
    private const XML_PATH_DELIVERY_TRANSIT_WINDOWS = 'byte8_horizon/delivery/transit_windows';

    /** @var int[]|null */
    private ?array $enabledStoreIds = null;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor,
        private readonly Json $json,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Every setting is read at store view scope, so each view can connect to
     * its own Horizon store. Null means the current store view (the admin
     * scope, and therefore the default values, in the backend and on the CLI).
     *
     * @return mixed
     */
    private function value(string $path, ?int $storeId = null)
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    private function flag(string $path, ?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Store views Horizon serves: active views where the module is enabled.
     * The product index holds one set of rows per view listed here.
     *
     * @return int[]
     */
    public function getEnabledStoreIds(): array
    {
        if ($this->enabledStoreIds === null) {
            $this->enabledStoreIds = [];
            foreach ($this->storeManager->getStores() as $store) {
                if ($store->getIsActive() && $this->isEnabled((int) $store->getId())) {
                    $this->enabledStoreIds[] = (int) $store->getId();
                }
            }
        }
        return $this->enabledStoreIds;
    }

    /**
     * For code that runs outside a storefront request (observers in the
     * admin, cron, CLI), where "enabled" at the current scope says nothing
     * about a view that was switched on by itself.
     */
    public function isEnabledInAnyStore(): bool
    {
        return $this->isEnabled() || $this->getEnabledStoreIds() !== [];
    }

    /**
     * Days between order placement and dispatch, used when an order hasn't shipped yet.
     * The short end of the range when a longer one is set (see getDeliveryHandlingDaysMax).
     */
    public function getDeliveryHandlingDays(): int
    {
        return max(0, (int) $this->value(self::XML_PATH_DELIVERY_HANDLING_DAYS));
    }

    /**
     * Long end of the store's handling time ("2 to 3 days"). Empty means
     * dispatch takes a fixed number of days, so it equals the short end.
     */
    public function getDeliveryHandlingDaysMax(): int
    {
        $min = $this->getDeliveryHandlingDays();
        $raw = $this->value(self::XML_PATH_DELIVERY_HANDLING_DAYS_MAX);
        if ($raw === null || trim((string) $raw) === '') {
            return $min;
        }
        return max($min, (int) $raw);
    }

    /**
     * `dates` or `days` for orders holding a product whose own handling time
     * is longer than the store's. Only ever narrows: a store that shows day
     * counts never gets dates back for slow items.
     */
    public function getDeliverySlowItemFormat(): string
    {
        if (!$this->showsDeliveryDates()) {
            return EstimateFormat::DAYS;
        }
        $value = (string) $this->value(self::XML_PATH_DELIVERY_SLOW_ITEM_FORMAT);
        return $value === EstimateFormat::DATES ? EstimateFormat::DATES : EstimateFormat::DAYS;
    }

    /**
     * Which days count when handling + transit days are added:
     * `calendar`, `mon_fri` or `mon_sat` (see Source\DeliveryDays).
     */
    public function getDeliveryDays(): string
    {
        return DeliveryDays::normalize($this->value(self::XML_PATH_DELIVERY_BUSINESS_DAYS));
    }

    /**
     * Whether handling + transit days skip at least Sundays.
     */
    public function isDeliveryBusinessDays(): bool
    {
        return $this->getDeliveryDays() !== DeliveryDays::CALENDAR;
    }

    /**
     * `dates` (arrival dates are sent) or `days` (day counts only; the
     * module keeps the dates to itself and still flags late orders).
     */
    public function getDeliveryEstimateFormat(): string
    {
        $value = (string) $this->value(self::XML_PATH_DELIVERY_ESTIMATE_FORMAT);
        return $value === EstimateFormat::DAYS ? EstimateFormat::DAYS : EstimateFormat::DATES;
    }

    public function showsDeliveryDates(): bool
    {
        return $this->getDeliveryEstimateFormat() === EstimateFormat::DATES;
    }

    /**
     * Configured transit windows: rows of {carrier, method, min_days, max_days}.
     *
     * @return array<int, array<string, string>>
     */
    public function getTransitWindows(): array
    {
        $raw = $this->value(self::XML_PATH_DELIVERY_TRANSIT_WINDOWS);
        if (empty($raw)) {
            return [];
        }
        if (is_array($raw)) {
            return array_values($raw);
        }
        try {
            $decoded = $this->json->unserialize((string) $raw);
        } catch (\Throwable) {
            return [];
        }
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->flag(self::XML_PATH_ENABLED, $storeId);
    }

    public function isAssistantEnabled(): bool
    {
        return $this->flag(self::XML_PATH_ASSISTANT_ENABLED);
    }

    /**
     * Whether the assistant may show an "Add to basket" button. The button
     * adds to the shopper's own basket through this module's
     * `horizon/cart/add`; the assistant itself never changes a basket.
     */
    public function isAssistantCartEnabled(?int $storeId = null): bool
    {
        return $this->flag(self::XML_PATH_ASSISTANT_CART_ENABLED, $storeId);
    }

    /**
     * Whether an AI agent connected through Horizon may build a basket link
     * for a shopper to open.
     */
    public function isAgentCartEnabled(?int $storeId = null): bool
    {
        return $this->flag(self::XML_PATH_AGENT_CART_ENABLED, $storeId);
    }

    /**
     * Cookie that must be present before the storefront widget loads (age
     * gates, consent walls). Empty = load the widget immediately.
     */
    public function getAssistantGateCookie(): string
    {
        return trim((string) $this->value(self::XML_PATH_ASSISTANT_GATE_COOKIE));
    }

    /**
     * Exact value the gate cookie must carry. Empty = any non-empty value.
     */
    public function getAssistantGateCookieValue(): string
    {
        return trim((string) $this->value(self::XML_PATH_ASSISTANT_GATE_COOKIE_VALUE));
    }

    /**
     * Optional window event the gate dispatches when the visitor passes, so
     * the widget loads at once instead of at the next cookie check.
     */
    public function getAssistantGateEvent(): string
    {
        return trim((string) $this->value(self::XML_PATH_ASSISTANT_GATE_EVENT));
    }

    /**
     * Viewport corner for the launcher: WidgetPosition::BOTTOM_RIGHT (default)
     * or BOTTOM_LEFT.
     */
    public function getAssistantPosition(): string
    {
        $value = (string) $this->value(self::XML_PATH_ASSISTANT_POSITION);

        return $value === WidgetPosition::BOTTOM_LEFT ? WidgetPosition::BOTTOM_LEFT : WidgetPosition::BOTTOM_RIGHT;
    }

    /**
     * Distance in px between the launcher and the bottom edge (default 24),
     * so it clears a theme's own back-to-top or cookie buttons.
     */
    public function getAssistantOffsetBottom(): int
    {
        return $this->offset($this->value(self::XML_PATH_ASSISTANT_OFFSET_BOTTOM));
    }

    /**
     * Distance in px between the launcher and the side edge (default 24).
     */
    public function getAssistantOffsetSide(): int
    {
        return $this->offset($this->value(self::XML_PATH_ASSISTANT_OFFSET_SIDE));
    }

    /**
     * @param mixed $raw
     */
    private function offset($raw): int
    {
        if ($raw === null || trim((string) $raw) === '' || !is_numeric($raw)) {
            return self::WIDGET_DEFAULT_OFFSET;
        }

        return max(0, min(self::WIDGET_MAX_OFFSET, (int) $raw));
    }

    /**
     * CMS page identifiers the assistant may read as store knowledge
     * (shipping, returns, FAQ…). Empty = auto-detect policy-looking pages.
     *
     * @return string[]
     */
    public function getKnowledgePageIdentifiers(): array
    {
        $value = (string) $this->value(self::XML_PATH_KNOWLEDGE_PAGES);
        if ($value === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    public function getApiKey(?int $storeId = null): ?string
    {
        $value = $this->value(self::XML_PATH_API_KEY, $storeId);
        if ($value) {
            return $this->encryptor->decrypt($value);
        }
        return null;
    }

    /**
     * The write key issued by the Horizon dashboard; null when the store is
     * read-only. Never used for catalog reads by the gateway.
     */
    public function getWriteApiKey(): ?string
    {
        $value = $this->value(self::XML_PATH_WRITE_API_KEY);
        if ($value) {
            $decrypted = trim((string) $this->encryptor->decrypt($value));
            return $decrypted !== '' ? $decrypted : null;
        }
        return null;
    }

    /**
     * Product visibility values a search may return. Falls back to
     * "Catalog, Search" when nothing usable is saved, so search never comes
     * back empty because of this setting.
     *
     * @return int[]
     */
    public function getSearchVisibility(?int $storeId = null): array
    {
        $saved = array_map(
            'intval',
            explode(',', (string) $this->value(self::XML_PATH_SEARCH_VISIBILITY, $storeId))
        );
        $chosen = array_values(array_intersect(SearchVisibility::VALUES, $saved));

        return $chosen !== [] ? $chosen : [SearchVisibility::DEFAULT];
    }

    /**
     * @return string[] Granted scopes, e.g. ['cms:write'].
     */
    public function getWriteScopes(): array
    {
        $value = (string) $this->value(self::XML_PATH_WRITE_SCOPES);
        if ($value === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * The diagnostics key issued by the Horizon dashboard (Support
     * diagnostics); null when the store exposes no integration diagnostics.
     * Accepted only by `/horizon/api/v1/diagnostics/*`.
     */
    public function getDiagnosticsApiKey(): ?string
    {
        $value = $this->value(self::XML_PATH_DIAGNOSTICS_API_KEY);
        if ($value) {
            $decrypted = trim((string) $this->encryptor->decrypt($value));
            return $decrypted !== '' ? $decrypted : null;
        }
        return null;
    }

    /**
     * Attribute codes (beyond the always-writable core fields) an agent may set
     * on products through the write key. Comma or newline separated in admin.
     *
     * @return string[]
     */
    public function getWritableProductAttributes(): array
    {
        $value = (string) $this->value(self::XML_PATH_WRITE_PRODUCT_ATTRIBUTES);
        $codes = preg_split('/[\s,]+/', $value) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $codes))));
    }

    /** Largest price or special-price move per write, in percent; 0 = no cap. */
    public function getMaxPriceChangePercent(): int
    {
        $value = $this->value(self::XML_PATH_WRITE_MAX_PRICE_CHANGE);
        return $value === null || $value === '' ? 50 : max(0, (int) $value);
    }

    /** Most SKUs one bulk product write may touch. */
    public function getMaxBulkProducts(): int
    {
        $value = $this->value(self::XML_PATH_WRITE_MAX_BULK_PRODUCTS);
        return $value === null || $value === '' ? 50 : max(1, (int) $value);
    }

    /** May an agent ship an order that still has an amount due? Default no. */
    public function isShipUnpaidAllowed(): bool
    {
        return $this->flag(self::XML_PATH_WRITE_SHIP_UNPAID);
    }

    /**
     * May an invoice created by an agent capture the payment through the
     * payment gateway (when the method supports it)? Default yes; off means
     * agents only record offline captures.
     */
    public function isOnlineCaptureAllowed(): bool
    {
        $value = $this->value(self::XML_PATH_WRITE_CAPTURE_ONLINE);
        return $value === null || $value === '' || (bool) $value;
    }

    /**
     * Custom customer attribute codes an agent may set. Comma or newline
     * separated in admin; empty = none.
     *
     * @return string[]
     */
    public function getWritableCustomerAttributes(): array
    {
        $value = (string) $this->value(self::XML_PATH_WRITE_CUSTOMER_ATTRIBUTES);
        $codes = preg_split('/[\s,]+/', $value) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $codes))));
    }

    public function getProductUrlSuffix(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_PATH_PRODUCT_URL_SUFFIX, ScopeInterface::SCOPE_STORE);
    }

    public function getCategoryUrlSuffix(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_PATH_CATEGORY_URL_SUFFIX, ScopeInterface::SCOPE_STORE);
    }

    public function getGatewayUrl(?int $storeId = null): ?string
    {
        $value = $this->value(self::XML_PATH_GATEWAY_URL, $storeId);
        if (!$value) {
            return null;
        }
        return rtrim((string) $value, '/');
    }
}
