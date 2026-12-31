<?php

/*
 * Blokbay crypto payments for EC-CUBE 4.2 / 4.3
 * (c) Blokbay, MIT License. https://blokbay.com/docs/api
 */

namespace Plugin\BlokbayPayment\Controller\Admin;

use Eccube\Common\Constant;
use Eccube\Controller\AbstractController;
use Eccube\Repository\PaymentRepository;
use Plugin\BlokbayPayment\Service\BlokbayApi;
use Plugin\BlokbayPayment\Service\BlokbayChat;
use Plugin\BlokbayPayment\Service\BlokbayConnect;
use Plugin\BlokbayPayment\Service\ChatStore;
use Plugin\BlokbayPayment\Service\ConnectStore;
use Plugin\BlokbayPayment\Entity\Config;
use Plugin\BlokbayPayment\Form\Type\Admin\ConfigType;
use Plugin\BlokbayPayment\Repository\ConfigRepository;
use Plugin\BlokbayPayment\Service\Method\BlokbayCrypto;
use Plugin\BlokbayPayment\Service\OrderUpdater;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Template;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class ConfigController extends AbstractController
{
    /** @var ConfigRepository */
    private $configRepository;
    /** @var PaymentRepository */
    private $paymentRepository;
    /** @var OrderUpdater */
    private $updater;

    /** @var CsrfTokenManagerInterface */
    private $csrf;
    /** @var ConnectStore */
    private $connectStore;
    /** @var ChatStore */
    private $chatStore;

    public function __construct(ConfigRepository $configRepository, PaymentRepository $paymentRepository, OrderUpdater $updater, CsrfTokenManagerInterface $csrf, ConnectStore $connectStore, ChatStore $chatStore)
    {
        $this->csrf = $csrf;
        $this->connectStore = $connectStore;
        $this->chatStore = $chatStore;
        $this->configRepository = $configRepository;
        $this->paymentRepository = $paymentRepository;
        $this->updater = $updater;
    }

    const SESSION_STATE = 'blokbay_payment.connect';
    /** CSRF token used only by the start link (the general token of the admin area never appears in a URL). */
    const START_TOKEN = 'blokbay_connect';

    /**
     * @Route("/%eccube_admin_route%/blokbay_payment/config", name="blokbay_payment_admin_config")
     * @Template("@BlokbayPayment/admin/config.twig")
     */
    public function index(Request $request)
    {
        $Config = $this->configRepository->get();
        $connect = $this->connect($Config, $request);
        $form = $this->createForm(ConfigType::class);
        $form->get('public_key')->setData($Config->getPublicKey());
        $form->get('api_base')->setData($Config->getApiBase());
        $form->handleRequest($request);
        $usd = BlokbayApi::supported($this->updater->shopCurrency()); // shop currency accepted by Blokbay

        if ($form->isSubmitted() && $form->isValid()) {
            $sk = trim((string) $form->get('secret_key')->getData());
            $wh = trim((string) $form->get('webhook_secret')->getData());
            if ($sk !== '') {
                $Config->setSecretKey($sk);
            }
            if ($wh !== '') {
                $Config->setWebhookSecret($wh);
            }
            $Config->setPublicKey(trim((string) $form->get('public_key')->getData()));
            $Config->setApiBase(rtrim(trim((string) $form->get('api_base')->getData()), '/'));
            $this->entityManager->persist($Config);
            $this->applyVisibility($Config);
            $this->entityManager->flush();
            $this->addSuccess($usd && $Config->isReady() ? 'blokbay_payment.admin.saved' : 'blokbay_payment.admin.saved_hidden', 'admin');

            return $this->redirectToRoute('blokbay_payment_admin_config');
        }
        $webhookUrl = $this->generateUrl('blokbay_payment_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL);
        list($advancedTitle, $advancedNote) = $connect->advanced();
        $result = (string) $request->query->get('blokbay_connect', '');

        return [
            'form' => $form->createView(),
            'Config' => $Config,
            'usd' => $usd,
            'currencies' => implode(', ', array_keys(BlokbayApi::CURRENCIES)),
            'currency' => $this->updater->shopCurrency(),
            'has_secret' => $Config->getSecretKey() !== '',
            'has_webhook' => $Config->getWebhookSecret() !== '',
            'webhook_url' => $webhookUrl,
            'connect_html' => $this->connectHtml($Config, $connect, $webhookUrl, preg_match('/^[a-z_]{1,20}$/', $result) ? $result : ''),
            'advanced_title' => $advancedTitle,
            'advanced_note' => $advancedNote,
            'chat_html' => (new BlokbayChat((string) $request->getLocale()))->settings($this->chatStore->get(), [
                'action' => $this->generateUrl('blokbay_payment_admin_chat'),
                'fields' => $this->tokenField(),
                'save' => trans('blokbay_payment.admin.save'),
            ]),
        ];
    }

    /**
     * Optional chat button: saved with its own form, apart from the payment settings (POST with the EC-CUBE CSRF token).
     *
     * @Route("/%eccube_admin_route%/blokbay_payment/chat", name="blokbay_payment_admin_chat", methods={"POST"})
     */
    public function chat(Request $request)
    {
        $this->isTokenValid(); // 403 without the CSRF token
        list($settings, $error) = (new BlokbayChat((string) $request->getLocale()))->accept($request->request->all('blokbay_chat'), $this->chatStore->get());
        $this->chatStore->set($settings);
        if ($error !== '') {
            $this->addError($error, 'admin');
        } else {
            $this->addSuccess('admin.common.save_complete', 'admin');
        }

        return $this->redirect($this->generateUrl('blokbay_payment_admin_config') . '#blokbay-chat');
    }

    /**
     * "Connect with Blokbay": starts the connection (GET with a CSRF token of its own; the state and the PKCE verifier stay in the session).
     *
     * @Route("/%eccube_admin_route%/blokbay_payment/connect/start", name="blokbay_payment_admin_connect_start", methods={"GET"})
     */
    public function connectStart(Request $request)
    {
        if (!$this->isCsrfTokenValid(self::START_TOKEN, (string) $request->query->get('t', ''))) {
            throw new AccessDeniedHttpException('CSRF token is invalid.');
        }
        $Config = $this->configRepository->get();
        $state = BlokbayConnect::newState() + ['admin' => (int) $this->getUser()->getId()];
        $request->getSession()->set(self::SESSION_STATE, $state);

        return new RedirectResponse($this->connect($Config, $request)->connectUrl([
            'site' => $this->siteUrl(),
            'return' => $this->generateUrl('blokbay_payment_admin_connect_return', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'webhook' => $this->generateUrl('blokbay_payment_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'platform' => 'eccube',
            'state' => $state['state'],
            'verifier' => $state['verifier'],
        ]));
    }

    /**
     * Return from Blokbay (a GET without token, as it comes from another site): accepted only with the one-time random state saved in the
     * session of this administrator (removed before the check, valid 30 minutes). Administrators only (admin area).
     *
     * @Route("/%eccube_admin_route%/blokbay_payment/connect/return", name="blokbay_payment_admin_connect_return", methods={"GET"})
     */
    public function connectReturn(Request $request)
    {
        $session = $request->getSession();
        $saved = $session->get(self::SESSION_STATE);
        $session->remove(self::SESSION_STATE);
        if (is_array($saved) && (int) (isset($saved['admin']) ? $saved['admin'] : 0) !== (int) $this->getUser()->getId()) {
            $saved = null;
        }
        $check = BlokbayConnect::checkReturn($saved, (string) $request->query->get('state', ''), (string) $request->query->get('code', ''), (string) $request->query->get('error', ''));
        if ($check !== 'ok') {
            return $this->back($check);
        }
        $Config = $this->configRepository->get();
        $res = $this->connect($Config, $request)->token((string) $request->query->get('code', ''), (string) $saved['verifier']);
        if (empty($res['secret_key'])) {
            return $this->back('failed');
        }
        $this->saveKeys($Config, $res, 'connect');

        return $this->back('connected');
    }

    /**
     * "Start with just a wallet": POST with the EC-CUBE CSRF token.
     *
     * @Route("/%eccube_admin_route%/blokbay_payment/connect/express", name="blokbay_payment_admin_connect_express", methods={"POST"})
     */
    public function connectExpress(Request $request)
    {
        $this->isTokenValid(); // 403 without the CSRF token
        $Config = $this->configRepository->get();
        $res = $this->connect($Config, $request)->express([
            'site' => $this->siteUrl(),
            'email' => (string) $request->request->get('blokbay_email', ''),
            'wallet' => (string) $request->request->get('blokbay_wallet', ''),
            'platform' => 'eccube',
            'webhook' => $this->generateUrl('blokbay_payment_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
        if (empty($res['secret_key'])) {
            return $this->back(isset($res['error']) ? $res['error'] : 'failed');
        }
        $this->saveKeys($Config, $res, 'express');

        return $this->back('activated');
    }

    private function back($result)
    {
        return $this->redirectToRoute('blokbay_payment_admin_config', ['blokbay_connect' => $result]);
    }

    /** @return BlokbayConnect helper in the language of the administrator */
    private function connect(Config $Config, Request $request)
    {
        return new BlokbayConnect($Config->getApiBase(), (string) $request->getLocale());
    }

    /** Origin (scheme, host, port) of this shop: the return and the webhook must be on this same host. */
    private function siteUrl()
    {
        $parts = parse_url($this->generateUrl('blokbay_payment_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL));

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private function siteHost()
    {
        $parts = parse_url($this->siteUrl());

        return $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private function applyVisibility(Config $Config)
    {
        // The payment method is shown at checkout only when the shop currency is accepted by Blokbay and the keys are saved.
        $Payment = $this->paymentRepository->findOneBy(['method_class' => BlokbayCrypto::class]);
        if ($Payment) {
            $Payment->setVisible(BlokbayApi::supported($this->updater->shopCurrency()) && $Config->isReady());
        }
    }

    private function saveKeys(Config $Config, array $keys, $via)
    {
        $Config->setSecretKey($keys['secret_key'])->setPublicKey($keys['public_key'])->setWebhookSecret($keys['webhook_secret']);
        // New keys: the date of the last signed event and the coins of the previous account do not apply any more.
        $this->connectStore->set(['email' => $keys['email'], 'via' => $via, 'time' => time()]);
        $this->entityManager->persist($Config);
        $this->applyVisibility($Config);
        $this->entityManager->flush();
    }

    /** Status panel and "Connect with Blokbay" box (HTML escaped by the helper), shown above the manual keys. */
    private function connectHtml(Config $Config, BlokbayConnect $connect, $webhookUrl, $result)
    {
        $data = $this->connectStore->get();
        $before = $data;
        // Server switch, kept 6 hours when on and 15 minutes when off or unreachable.
        $cached = isset($data['status']) && is_array($data['status']) ? $data['status'] : null;
        if ($cached && isset($cached['base'], $cached['t']) && $cached['base'] === $connect->base() && (int) $cached['t'] > time() - (!empty($cached['connect']) ? 21600 : 900)) {
            $status = $cached;
        } else {
            $status = $connect->status() + ['base' => $connect->base(), 't' => time()];
            $data['status'] = $status;
        }
        $start = $this->generateUrl('blokbay_payment_admin_connect_start', ['t' => $this->csrf->getToken(self::START_TOKEN)->getValue()]);
        $html = '';
        if ($Config->getSecretKey() !== '') {
            $acc = $connect->account($Config->getSecretKey());
            if (isset($acc['_code']) && 200 === (int) $acc['_code']) {
                $data['coins'] = BlokbayConnect::coins($acc);
            }
            $html .= $connect->statusPanel($acc, isset($data['seen']) ? (int) $data['seen'] : 0, $this->siteHost(), !empty($status['connect']) ? $start : $connect->base() . '/dashboard/gateway#keys');
        }
        if ($data !== $before) {
            $this->connectStore->set($data);
        }
        $html .= $connect->box($Config->getSecretKey() !== '', isset($data['email']) ? (string) $data['email'] : '', $status, $start, [
            'action' => $this->generateUrl('blokbay_payment_admin_connect_express'),
            'fields' => $this->tokenField(),
            'email' => '',
        ], $result);

        return $html;
    }

    private function tokenField()
    {
        return '<input type="hidden" name="' . BlokbayConnect::e(Constant::TOKEN_NAME) . '" value="' . BlokbayConnect::e($this->tokenValue()) . '">';
    }

    private function tokenValue()
    {
        return $this->csrf->getToken(Constant::TOKEN_NAME)->getValue();
    }
}
