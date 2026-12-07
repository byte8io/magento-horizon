<?php

declare(strict_types=1);

namespace Byte8\Horizon\Controller\Cart;

use Byte8\Horizon\Model\Assisted\CartService;
use Byte8\Horizon\Model\Config;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Psr\Log\LoggerInterface;

/**
 * POST horizon/cart/add — the assistant widget's "Add to basket" button.
 *
 * Called by the shopper's browser, in their own session, with the form key
 * every storefront add-to-cart carries. The gateway never calls this: the
 * assistant can only offer the button.
 *
 * Fields: form_key, sku, qty, options (JSON object, option code => label),
 * conversation_id (optional, the Horizon conversation the button was in).
 * Answers JSON: { ok, message?, cart?: { qty, url } }.
 */
class Add implements HttpPostActionInterface, CsrfAwareActionInterface
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResponseInterface $response,
        private readonly JsonFactory $jsonFactory,
        private readonly FormKeyValidator $formKeyValidator,
        private readonly Config $config,
        private readonly CartService $cartService,
        private readonly EventManager $eventManager,
        private readonly UrlInterface $urlBuilder,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Json
    {
        if (!$this->config->isEnabled()
            || !$this->config->isAssistantEnabled()
            || !$this->config->isAssistantCartEnabled()
        ) {
            return $this->answer(404, ['ok' => false, 'message' => (string) __('Not available.')]);
        }

        $sku = trim((string) $this->request->getParam('sku'));
        if ($sku === '' || strlen($sku) > 64) {
            return $this->answer(400, ['ok' => false, 'message' => (string) __('This product is no longer available.')]);
        }
        $qty = (float) $this->request->getParam('qty', 1);
        $conversationId = trim((string) $this->request->getParam('conversation_id'));
        if (!preg_match(self::UUID, $conversationId)) {
            $conversationId = null;
        }

        try {
            $product = $this->cartService->add($sku, $qty, $this->options(), $conversationId);
            // What the storefront's own add-to-cart announces, for themes and
            // tracking modules that listen for it.
            $this->eventManager->dispatch('checkout_cart_add_product_complete', [
                'product' => $product,
                'request' => $this->request,
                'response' => $this->response,
            ]);
        } catch (LocalizedException $e) {
            return $this->answer(422, ['ok' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Horizon: add to basket from the assistant failed: ' . $e->getMessage());

            return $this->answer(500, ['ok' => false, 'message' => '']);
        }

        return $this->answer(200, [
            'ok' => true,
            'cart' => [
                'qty' => (float) $this->cartService->getCart()->getQuote()->getItemsQty(),
                'url' => $this->urlBuilder->getUrl('checkout/cart', ['_secure' => true]),
            ],
        ]);
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return new InvalidRequestException(
            $this->answer(403, ['ok' => false, 'message' => (string) __('Please reload the page and try again.')])
        );
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        // Always the form key: an AJAX header alone must not be enough to
        // change a basket.
        return $this->formKeyValidator->validate($request);
    }

    /**
     * @return array<string, string>
     */
    private function options(): array
    {
        $raw = (string) $this->request->getParam('options', '');
        if ($raw === '' || strlen($raw) > 2000) {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $options = [];
        foreach ($decoded as $code => $label) {
            if (is_string($code) && is_scalar($label)) {
                $options[$code] = (string) $label;
            }
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function answer(int $status, array $body): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHttpResponseCode($status);
        $result->setHeader('Cache-Control', 'no-store', true);

        return $result->setData($body);
    }
}
