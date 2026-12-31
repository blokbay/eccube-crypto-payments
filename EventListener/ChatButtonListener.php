<?php

/*
 * Blokbay crypto payments for EC-CUBE 4.2 / 4.3
 * (c) Blokbay, MIT License. https://blokbay.com/docs/api
 */

namespace Plugin\BlokbayPayment\EventListener;

use Eccube\Request\Context;
use Plugin\BlokbayPayment\Service\BlokbayChat;
use Plugin\BlokbayPayment\Service\ChatStore;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Optional chat button at the end of the pages of the shop: a plain link, never on the cart and checkout pages.
 */
class ChatButtonListener implements EventSubscriberInterface
{
    /** @var ChatStore */
    private $store;
    /** @var Context */
    private $context;

    public function __construct(ChatStore $store, Context $context)
    {
        $this->store = $store;
        $this->context = $context;
    }

    public static function getSubscribedEvents()
    {
        return [KernelEvents::RESPONSE => 'onResponse'];
    }

    public function onResponse(ResponseEvent $event)
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $route = (string) $request->attributes->get('_route');
        if (!$event->isMainRequest() || $route === '' || $response->getStatusCode() !== 200 || preg_match('/cart|shopping|checkout|payment|blokbay/i', $route) || !$this->context->isFront()) {
            return;
        }
        $page = $response->getContent();
        $end = is_string($page) ? strripos($page, '</body>') : false;
        if ($end === false) {
            return;
        }
        $saved = $this->store->get();
        $html = $saved === '' ? '' : (new BlokbayChat($request->getLocale()))->floating($saved);
        if ($html !== '') {
            $response->setContent(substr($page, 0, $end) . $html . substr($page, $end));
        }
    }
}
