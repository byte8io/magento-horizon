<?php

declare(strict_types=1);

namespace Byte8\Horizon\Model\Config\Source;

use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Product visibility values a merchant may open to search. "Not Visible
 * Individually" is never offered: those are the children of configurable,
 * bundle and grouped products, reached through their parent.
 */
class SearchVisibility implements OptionSourceInterface
{
    public const DEFAULT = Visibility::VISIBILITY_BOTH;

    public const VALUES = [
        Visibility::VISIBILITY_IN_CATALOG,
        Visibility::VISIBILITY_IN_SEARCH,
        Visibility::VISIBILITY_BOTH,
    ];

    /**
     * @return array<int, array{value: int, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Visibility::VISIBILITY_IN_CATALOG, 'label' => __('Catalog')],
            ['value' => Visibility::VISIBILITY_IN_SEARCH, 'label' => __('Search')],
            ['value' => Visibility::VISIBILITY_BOTH, 'label' => __('Catalog, Search')],
        ];
    }
}
