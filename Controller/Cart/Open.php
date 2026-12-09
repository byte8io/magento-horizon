<?php

declare(strict_types=1);

namespace Byte8\Horizon\Controller\Cart;

use Byte8\Horizon\Model\Assisted\CartService;
use Byte8\Horizon\Model\Assisted\Storage;
use Byte8\Horizon\Model\Config;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Psr\Log\LoggerInterface;

/**
 * GET horizon/cart/open/t/<token>
 *
 * The link an outside AI agent hands a shopper. Opening it adds the lines
 * the agent chose to the shopper's own basket, through the storefront cart
 * model, and sends them to the basket page to check and pay as usual.
 */
class Open implements HttpGetActionInterface
{
    private const SESSION_KEY = 'byte8_horizon_opened_links';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirectFactory,
        private readonly Config $config,
        private readonly Storage $storage,
        private readonly CartService $cartService,
        private readonly CheckoutSession $checkoutSession,
        private readonly MessageManager $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect
    {
        $redirect = $this->redirectFactory->create()->setPath('checkout/cart');

        $token = (string) $this->request->getParam('t');
        $link = null;
        if ($this->config->isEnabled()
            && $this->config->isAgentCartEnabled()
            && preg_match('/^[0-9a-f]{32}$/', $token)
        ) {
            $link = $this->storage->loadLink($token);
        }
        if ($link === null) {
            $this->messageManager->addNoticeMessage(
                __('This basket link is no longer valid. Please add the products again.')
            );
            return $redirect;
        }

        // Reloading the page, or the browser fetching the link twice, must
        // not double the basket.
        $opened = (array) $this->checkoutSession->getData(self::SESSION_KEY);
        if (in_array($token, $opened, true)) {
            return $redirect;
        }

        $lines = json_decode((string) $link['line_items'], true);
        $added = 0;
        foreach (is_array($lines) ? $lines : [] as $line) {
            $sku = (string) ($line['sku'] ?? '');
            try {
                $product = $this->cartService->add(
                    $sku,
                    (float) ($line['qty'] ?? 1),
                    is_array($line['options'] ?? null) ? $line['options'] : [],
                    null,
                    Storage::SOURCE_AGENT
                );
                $added++;
                $this->messageManager->addSuccessMessage(__('You added %1 to your basket.', $product->getName()));
            } catch (LocalizedException $e) {
                $this->messageManager->addErrorMessage(__('%1 could not be added: %2', $sku, $e->getMessage()));
            } catch (\Throwable $e) {
                $this->logger->error('Horizon: basket link line failed: ' . $e->getMessage(), ['exception' => $e]);
                $this->messageManager->addErrorMessage(__('%1 could not be added.', $sku));
            }
        }

        if ($added > 0) {
            $opened[] = $token;
            $this->checkoutSession->setData(self::SESSION_KEY, array_slice($opened, -20));
            $this->storage->markLinkOpened((int) $link['link_id']);
        }

        return $redirect;
    }
}
