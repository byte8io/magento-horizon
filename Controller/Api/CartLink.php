<?php

declare(strict_types=1);

namespace Byte8\Horizon\Controller\Api;

use Byte8\Horizon\Model\Assisted\CartLink as CartLinkService;
use Byte8\Horizon\Model\Config;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;

/**
 * POST /horizon/api/v1/cart-link
 *
 * Body: {"items": [{"sku": "...", "qty": 1, "options": {"size": "M"}}]}.
 * Checks the lines and returns a link the shopper opens to get them in their
 * own basket. Accepts the read key: nothing in the store changes until a
 * shopper opens the link.
 */
class CartLink extends AbstractAction implements HttpPostActionInterface
{
    public function __construct(
        RequestInterface $request,
        JsonFactory $jsonFactory,
        Config $config,
        private readonly CartLinkService $cartLink,
        private readonly JsonSerializer $serializer
    ) {
        parent::__construct($request, $jsonFactory, $config);
    }

    protected function handleRequest(Json $result): Json
    {
        if (!$this->request->isPost()) {
            return $result->setHttpResponseCode(405)->setData(['error' => 'Use POST', 'code' => 'METHOD_NOT_ALLOWED']);
        }
        if (!$this->config->isAgentCartEnabled()) {
            return $result->setHttpResponseCode(403)->setData([
                'error' => 'Basket links for AI agents are switched off for this store',
                'code' => 'CART_LINKS_DISABLED',
            ]);
        }

        try {
            $body = $this->serializer->unserialize((string) $this->request->getContent());
        } catch (\Throwable) {
            $body = null;
        }
        $items = is_array($body) ? ($body['items'] ?? null) : null;
        if (!is_array($items) || $items === []) {
            return $result->setHttpResponseCode(400)->setData([
                'error' => 'Body must be JSON with a non-empty "items" list',
                'code' => 'BAD_REQUEST',
            ]);
        }
        if (count($items) > CartLinkService::MAX_LINES) {
            return $result->setHttpResponseCode(400)->setData([
                'error' => sprintf('At most %d lines per basket link', CartLinkService::MAX_LINES),
                'code' => 'TOO_MANY_LINES',
            ]);
        }

        return $result->setData($this->cartLink->create($items));
    }
}
