<?php

/*
 * Blokbay crypto payments for EC-CUBE 4.2 / 4.3
 * (c) Blokbay, MIT License. https://blokbay.com/docs/api
 */

namespace Plugin\BlokbayPayment\Service;

/**
 * One-click connection to Blokbay ("Connect with Blokbay" and "start with just a wallet") and status panel.
 *
 * Framework-neutral copy of plugins/php-shared/BlokbayConnect.php.tpl (written by scripts/php-shared-sync.py: do not edit
 * here). The platform code stores the state, the keys and the date of the last signed event; this class talks to Blokbay,
 * checks the answers and builds the HTML of the settings page.
 *
 * Flow A: connectUrl() -> https://blokbay.com/connect (sign in, confirm the wallet) -> return URL of the platform with
 * code and state -> checkReturn() and token() (PKCE: the verifier never leaves this site before the exchange).
 * Flow B: express() creates a new Blokbay account for the email and the wallet (never an existing account).
 */
class BlokbayConnect
{
    public const DEFAULT_BASE = 'https://blokbay.com';
    public const WALLET_GUIDE = 'https://blokbay.com/guides/which-wallet-receive-crypto-payments-seller';

    /** @var string */
    private $base;
    /** @var string */
    private $lang;
    /** @var callable|null */
    private $transport;

    /**
     * Translations of the texts below (English is the key), written by scripts/php-shared-sync.py from
     * plugins/wordpress-shared/connect-i18n.json for the languages of this plugin.
     *
     * @var array
     */
    private static $i18n = [
        'ja' => [
            'Sorry, you are not allowed to do that.' => '申し訳ありませんが、この操作を行う権限がありません。',
            'OK:' => 'OK：',
            'To do:' => '要対応：',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => '保存されているシークレットキーを Blokbay が受け付けません（置き換えられたか、入力に誤りがあります）。支払いを作成できません。',
            'Connect again' => '再接続',
            'Blokbay could not be reached right now, so the status cannot be shown. Reload this page in a minute.' => '現在 Blokbay に接続できないため、ステータスを表示できません。1 分後にこのページを再読み込みしてください。',
            'Connected: the API keys are valid.' => '接続済み：API キーは有効です。',
            'Wallet set: your customers can pay with %s.' => 'ウォレット設定済み：お客様は %s で支払えます。',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'ウォレットアドレスが未設定です。受取先アドレスを追加するまで、お客様は支払えません。',
            'Add your wallet' => 'ウォレットを追加',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => '支払い通知が設定されていません。Blokbay がこのサイトのアドレスを把握していないため、支払いはお客様が戻ったときにのみ確認されます。',
            'Payment notifications go to another site (%s), not to this site.' => '支払い通知はこのサイトではなく、別のサイト（%s）に送られています。',
            'Payment notifications work: last event received on %s.' => '支払い通知は正常です：最後のイベント受信日時 %s。',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'このサイトにはまだ支払い通知が届いていません。Blokbay ダッシュボードからテストイベントを送信し、このページを再読み込みしてください。',
            'Send a test event' => 'テストイベントを送信',
            'Last payment received: %1$s %2$s on %3$s.' => '最後に受け取った支払い：%1$s %2$s（%3$s）。',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'まだ支払いを受け取っていません。1 USD の実際のテスト支払いを行い、ウォレットに届くのを確認してください。',
            'Status' => 'ステータス',
            'Make a 1 USD test payment' => '1 USD のテスト支払いを行う',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'サイトが Blokbay に接続されました。キーと支払い通知は設定済みです。',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => '暗号資産の支払いが有効になり、ウォレットに直接届きます。Blokbay アカウントを作成しました。受信トレイを確認してダッシュボードを開いてください。',
            'The connection was cancelled. Nothing was changed.' => '接続はキャンセルされました。変更はありません。',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => '接続を確認できませんでした（期限切れか、別のブラウザで開始されました）。もう一度ボタンを押してください。',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay が接続を完了できませんでした。1 分後にもう一度試すか、詳細設定に API キーを貼り付けてください。',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'このメールアドレスにはすでに Blokbay アカウントがあります。「Connect with Blokbay」でこのサイトを接続してください。',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => '現在、ここからの有効化が多すぎます。「Connect with Blokbay」を使うか、後でもう一度お試しください。',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'ウォレットアドレスが無効です。EVM アドレス（0x に続く 40 文字）を貼り付けてください。',
            'Enter a valid email address.' => '有効なメールアドレスを入力してください。',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'ワンクリック有効化には、このサイトの公開 https アドレスが必要です。代わりに詳細設定に API キーを貼り付けてください。',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Blokbay に接続済み',
            'Blokbay account: %s' => 'Blokbay アカウント：%s',
            'Open the Blokbay dashboard' => 'Blokbay ダッシュボードを開く',
            'Connect with Blokbay in one click' => 'ワンクリックで Blokbay に接続',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Blokbay にログイン（またはアカウントを作成）し、受取先のウォレットを確認してここに戻ります。キーと支払い通知は自動で設定されます。コピーは不要です。',
            'Or start with just a wallet' => 'またはウォレットだけで始める',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => '受取先のウォレットアドレスとメールアドレスを入力してください。支払いはすぐに利用でき、そのウォレットに直接届きます。Blokbay アカウントを作成し、ダッシュボードへのリンクをメールでお送りします。',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'ウォレットアドレス（EVM：Ethereum、Polygon、BNB Chain、Base、Arbitrum）',
            'Email' => 'メールアドレス',
            'Activate' => '有効化',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => '公開アドレスのみ：Blokbay が秘密鍵やリカバリーフレーズを尋ねることはありません。すでに Blokbay アカウントをお持ちですか？「Connect with Blokbay」を使ってください。',
            'No wallet yet? Create one in 2 minutes.' => 'ウォレットをお持ちでないですか？2 分で作成できます。',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => '取引所の入金アドレスは使わず、自分で鍵を管理するウォレットを使ってください。',
            'Which wallet to choose' => 'ウォレットの選び方',
            'Advanced settings: API keys (for developers)' => '詳細設定：API キー（開発者向け）',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'これらの項目は接続時に自動で入力されます。キーを自分で管理する場合のみ、手動で貼り付けてください。',
        ],
    ];

    /**
     * @param string $base API address (https, or http://localhost for a local test server)
     * @param string $lang Language code of the administrator (it, it_IT, it-it...).
     * @param callable|null $transport function ($method, $url, array $headers, $body) returning array('code' => int, 'body' => string)
     */
    public function __construct($base = '', $lang = 'en', $transport = null)
    {
        $this->base = self::cleanBase($base);
        $this->lang = self::language($lang);
        $this->transport = $transport;
    }

    /**
     * API address: https only (http for localhost), default https://blokbay.com.
     *
     * @param string $base
     *
     * @return string
     */
    public static function cleanBase($base)
    {
        $base = rtrim(trim((string) $base), '/');
        $parts = $base !== '' ? parse_url($base) : false;
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return self::DEFAULT_BASE;
        }
        $local = in_array($parts['host'], ['localhost', '127.0.0.1'], true);
        if ('https' !== $parts['scheme'] && !('http' === $parts['scheme'] && $local)) {
            return self::DEFAULT_BASE;
        }

        return $base;
    }

    /**
     * @return string
     */
    public function base()
    {
        return $this->base;
    }

    /**
     * Key of the translation table for a language code, '' for English or a language without translations.
     *
     * @param string $code
     *
     * @return string
     */
    public static function language($code)
    {
        $code = strtolower(substr(preg_replace('/[^A-Za-z]/', '', (string) $code), 0, 2));
        foreach (array_keys(self::$i18n) as $key) {
            if (strtolower(substr($key, 0, 2)) === $code) {
                return $key;
            }
        }

        return '';
    }

    /**
     * Two-letter language sent to Blokbay (pages and emails in the language of the administrator).
     *
     * @return string
     */
    public function lang2()
    {
        return $this->lang !== '' ? substr($this->lang, 0, 2) : 'en';
    }

    /**
     * Translated text.
     *
     * @param string $text english text
     *
     * @return string
     */
    public function t($text)
    {
        if ($this->lang !== '' && isset(self::$i18n[$this->lang][$text]) && self::$i18n[$this->lang][$text] !== '') {
            return self::$i18n[$this->lang][$text];
        }

        return $text;
    }

    /**
     * Random hexadecimal string.
     *
     * @param int $bytes
     *
     * @return string
     */
    public static function random($bytes)
    {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($bytes));
        }

        return bin2hex(openssl_random_pseudo_bytes($bytes));
    }

    /**
     * New state and PKCE verifier, to keep in the session (or in the settings) until the administrator comes back.
     *
     * @return array state, verifier, time
     */
    public static function newState()
    {
        return ['state' => self::random(20), 'verifier' => self::random(32), 'time' => time()];
    }

    /**
     * Address of the Blokbay connect page.
     *
     * @param array $p site, return, webhook, platform, state, verifier
     *
     * @return string
     */
    public function connectUrl(array $p)
    {
        $query = [
            'site' => rtrim((string) $p['site'], '/'),
            'return' => (string) $p['return'],
            'webhook' => isset($p['webhook']) ? (string) $p['webhook'] : '',
            'platform' => (string) $p['platform'],
            'state' => (string) $p['state'],
            'code_challenge' => hash('sha256', (string) $p['verifier']),
            'lang' => $this->lang2(),
        ];

        return $this->base . '/connect?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Checks the return from Blokbay. Result: 'ok', 'state' (expired, another browser, replay), 'cancelled' or 'failed'.
     *
     * @param array|null $saved state and verifier saved by the platform (delete them before calling this)
     * @param string $state
     * @param string $code
     * @param string $error
     *
     * @return string
     */
    public static function checkReturn($saved, $state, $code, $error = '')
    {
        $state = (string) $state;
        if (!is_array($saved) || empty($saved['state']) || empty($saved['verifier']) || $state === ''
            || !hash_equals((string) $saved['state'], $state)
            || (isset($saved['time']) && (int) $saved['time'] < time() - 1800)) {
            return 'state';
        }
        if ((string) $error !== '') {
            return 'cancelled';
        }
        if (!preg_match('/^[0-9a-f]{64}$/', (string) $code)) {
            return 'failed';
        }

        return 'ok';
    }

    /**
     * Server switch: array('connect' => bool, 'express' => bool). Both false when Blokbay cannot be reached.
     *
     * @return array
     */
    public function status()
    {
        $res = $this->send('GET', '/api/v1/connect/status', null, '');

        return ['connect' => !empty($res['connect']), 'express' => !empty($res['express'])];
    }

    /**
     * Exchanges the one-time code for the keys.
     *
     * @param string $code
     * @param string $verifier
     *
     * @return array keys (see keys()) or array('error' => ...)
     */
    public function token($code, $verifier)
    {
        return $this->keysOrError($this->send('POST', '/api/v1/connect/token', ['code' => (string) $code, 'code_verifier' => (string) $verifier], ''));
    }

    /**
     * Wallet-only start: new Blokbay account for this email, keys and webhook.
     *
     * @param array $p site, email, wallet, platform, webhook
     *
     * @return array keys (see keys()) or array('error' => wallet|email|account_exists|rate_limited|site|failed)
     */
    public function express(array $p)
    {
        $wallet = trim((string) $p['wallet']);
        $email = trim((string) $p['email']);
        if (!self::validWallet($wallet)) {
            return ['error' => 'wallet'];
        }
        if (!self::validEmail($email)) {
            return ['error' => 'email'];
        }
        $res = $this->keysOrError($this->send('POST', '/api/v1/connect/express', [
            'site' => rtrim((string) $p['site'], '/'),
            'email' => $email,
            'wallet' => $wallet,
            'platform' => (string) $p['platform'],
            'webhook' => isset($p['webhook']) ? (string) $p['webhook'] : '',
            'lang' => $this->lang2(),
        ], ''));
        if (isset($res['error']) && !in_array($res['error'], ['account_exists', 'rate_limited', 'wallet', 'email', 'site'], true)) {
            $res['error'] = 'failed';
        }

        return $res;
    }

    /**
     * Status of the account (GET /api/v1/account): yes/no flags, coins and dates only. '_code' is the HTTP status.
     *
     * @param string $secretKey
     *
     * @return array
     */
    public function account($secretKey)
    {
        return $this->send('GET', '/api/v1/account', null, (string) $secretKey);
    }

    /**
     * @param string $wallet
     *
     * @return bool
     */
    public static function validWallet($wallet)
    {
        return (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', (string) $wallet);
    }

    /**
     * @param string $email
     *
     * @return bool
     */
    public static function validEmail($email)
    {
        return strlen((string) $email) <= 254 && false !== filter_var((string) $email, FILTER_VALIDATE_EMAIL);
    }

    /**
     * Keys of an answer of /connect/token or /connect/express, checked one by one.
     *
     * @param array $res
     *
     * @return array|null secret_key, public_key, webhook_secret, email
     */
    public static function keys(array $res)
    {
        $sk = isset($res['secret_key']) && is_string($res['secret_key']) ? $res['secret_key'] : '';
        $pk = isset($res['public_key']) && is_string($res['public_key']) ? $res['public_key'] : '';
        $wh = isset($res['webhook_secret']) && is_string($res['webhook_secret']) ? $res['webhook_secret'] : '';
        if (!preg_match('/^sk_live_[0-9a-f]{48}$/', $sk) || !preg_match('/^pk_live_[0-9a-f]{8,64}$/', $pk) || !preg_match('/^whsec_[0-9a-f]{16,128}$/', $wh)) {
            return null;
        }
        $email = isset($res['account']['email']) && is_string($res['account']['email']) && self::validEmail($res['account']['email']) ? $res['account']['email'] : '';

        return ['secret_key' => $sk, 'public_key' => $pk, 'webhook_secret' => $wh, 'email' => $email];
    }

    /**
     * Coins the account can receive, from an answer of account().
     *
     * @param array $acc
     *
     * @return array
     */
    public static function coins(array $acc)
    {
        $coins = [];
        if (isset($acc['coins']) && is_array($acc['coins'])) {
            foreach ($acc['coins'] as $coin) {
                if (is_string($coin) && in_array($coin, ['USDT', 'USDC', 'ETH', 'BTC', 'SOL'], true)) {
                    $coins[] = $coin;
                }
            }
        }

        return array_values(array_unique($coins));
    }

    /**
     * Replaces the default list of coins of a text ("USDT, USDC, ETH, BTC or SOL", also translated or with a comma) with the
     * coins the account can really receive. Texts without that list, and an empty or full list, leave the text unchanged.
     *
     * @param string $text
     * @param mixed $coins list of coins (anything else leaves the text unchanged)
     *
     * @return string
     */
    public static function onlyMyCoins($text, $coins)
    {
        $coins = is_array($coins) ? array_values(array_intersect(['USDT', 'USDC', 'ETH', 'BTC', 'SOL'], $coins)) : [];
        if (!$coins || 5 === count($coins)) {
            return (string) $text;
        }

        return (string) preg_replace('/USDT, USDC, ETH, BTC(?:, | \S{1,8} )SOL/u', implode(', ', $coins), (string) $text, 1);
    }

    /**
     * Notice for a result code: array(type, text) with type success, warning or error; null for an unknown code.
     *
     * @param string $result
     *
     * @return array|null
     */
    public function message($result)
    {
        $m = [
            'connected' => ['success', 'Your site is connected to Blokbay: the keys and the payment notifications are set up.'],
            'activated' => ['success', 'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.'],
            'cancelled' => ['warning', 'The connection was cancelled. Nothing was changed.'],
            'state' => ['error', 'The connection could not be verified (it expired or was started in another browser). Click the button again.'],
            'failed' => ['error', 'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.'],
            'account_exists' => ['warning', 'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.'],
            'rate_limited' => ['warning', 'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.'],
            'wallet' => ['error', 'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).'],
            'email' => ['error', 'Enter a valid email address.'],
            'site' => ['error', 'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.'],
        ];

        return isset($m[$result]) ? [$m[$result][0], $this->t($m[$result][1])] : null;
    }

    /**
     * Status panel (shown when keys are saved).
     *
     * @param array $acc answer of account()
     * @param int $webhookSeen unix time of the last signed event received by the plugin, 0 if none
     * @param string $siteHost host (and port) of this site, to compare with the webhook of the account
     * @param string $againUrl address of "Connect again" (start of flow A)
     *
     * @return string
     */
    public function statusPanel(array $acc, $webhookSeen, $siteHost, $againUrl)
    {
        $code = isset($acc['_code']) ? (int) $acc['_code'] : 0;
        $rows = '';
        if (200 !== $code || empty($acc['public_key'])) {
            if (401 === $code) {
                $rows .= $this->row('keys', false, $this->t('Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.'), $this->t('Connect again'), $againUrl);
            } else {
                $rows .= $this->row('keys', false, $this->t('Blokbay could not be reached right now, so the status cannot be shown. Reload this page in a minute.'));
            }

            return $this->panel($rows, false);
        }
        $rows .= $this->row('keys', true, $this->t('Connected: the API keys are valid.'));
        $coins = self::coins($acc);
        if (!empty($acc['can_receive']) && $coins) {
            $rows .= $this->row('wallet', true, sprintf($this->t('Wallet set: your customers can pay with %s.'), implode(', ', $coins)));
        } else {
            $rows .= $this->row('wallet', false, $this->t('No wallet address yet: customers cannot pay until you add the address where you want to be paid.'), $this->t('Add your wallet'), $this->base . '/dashboard/settings');
        }
        $whHost = isset($acc['webhook']['host']) && is_string($acc['webhook']['host']) ? $acc['webhook']['host'] : '';
        if (empty($acc['webhook']['set'])) {
            $rows .= $this->row('webhook', false, $this->t('Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.'), $this->t('Connect again'), $againUrl);
        } elseif ($whHost !== '' && strtolower($whHost) !== strtolower((string) $siteHost)) {
            $rows .= $this->row('webhook', false, sprintf($this->t('Payment notifications go to another site (%s), not to this site.'), $whHost), $this->t('Connect again'), $againUrl);
        } elseif ((int) $webhookSeen > 0) {
            $rows .= $this->row('webhook', true, sprintf($this->t('Payment notifications work: last event received on %s.'), gmdate('Y-m-d H:i', (int) $webhookSeen) . ' UTC'));
        } else {
            $rows .= $this->row('webhook', false, $this->t('No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.'), $this->t('Send a test event'), $this->base . '/dashboard/gateway#webhook');
        }
        $last = isset($acc['last_paid_payment']) && is_array($acc['last_paid_payment']) ? $acc['last_paid_payment'] : [];
        $amount = isset($last['amount']) && is_scalar($last['amount']) && preg_match('/^\d{1,12}(\.\d{1,8})?$/', (string) $last['amount']) ? (string) $last['amount'] : '';
        $currency = isset($last['currency']) && is_string($last['currency']) && preg_match('/^[A-Z]{3,5}$/', $last['currency']) ? $last['currency'] : '';
        $when = isset($last['paid_at']) && is_string($last['paid_at']) ? strtotime($last['paid_at']) : 0;
        if ($amount !== '' && $currency !== '' && $when) {
            $rows .= $this->row('payment', true, sprintf($this->t('Last payment received: %1$s %2$s on %3$s.'), $amount, $currency, gmdate('Y-m-d H:i', $when) . ' UTC'));
        } else {
            $rows .= $this->row('payment', false, $this->t('No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.'));
        }

        return $this->panel($rows, true);
    }

    /**
     * "Connect with Blokbay" box: button, wallet-only form, help for who has no wallet; or the connected account.
     *
     * @param bool $connected keys are saved
     * @param string $email email of the connected Blokbay account ('' if unknown)
     * @param array $status answer of status()
     * @param string $startUrl address that starts flow A on this site
     * @param array $express action (form address), fields (hidden fields, already escaped HTML), email (default email)
     * @param string $result result code to show as a notice ('' for none)
     *
     * @return string '' when the server has the connection switched off
     */
    public function box($connected, $email, array $status, $startUrl, array $express, $result = '')
    {
        if (empty($status['connect'])) {
            return '';
        }
        $html = '<div id="blokbay-connect-box" style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #b8935a;padding:16px 20px;max-width:760px;margin:0 0 16px">';
        $notice = $result !== '' ? $this->message($result) : null;
        if ($notice) {
            $color = 'success' === $notice[0] ? '#00a32a' : ('warning' === $notice[0] ? '#dba617' : '#d63638');
            $html .= '<div id="blokbay-connect-result" data-result="' . self::e($result) . '" role="status" style="border-left:4px solid ' . $color . ';background:#f6f7f7;padding:8px 12px;margin:0 0 14px"><p style="margin:0">' . self::e($notice[1]) . '</p></div>';
        }
        $button = '<a class="btn btn-primary button action-primary" id="blokbay-connect-button" href="' . self::e($startUrl) . '" style="display:inline-block;background:#1d2327;color:#fff;border-radius:4px;padding:10px 18px;text-decoration:none;font-weight:600">' . self::e($this->t('Connect with Blokbay')) . '</a>';
        if ($connected) {
            $html .= '<h3 style="margin:0 0 6px">' . self::e($this->t('Connected to Blokbay')) . '</h3>';
            if ($email !== '') {
                $html .= '<p id="blokbay-connect-account">' . self::e(sprintf($this->t('Blokbay account: %s'), $email)) . '</p>';
            }
            $html .= '<p><a class="btn btn-default button" href="' . self::e($this->base . '/dashboard/gateway') . '" target="_blank" rel="noopener noreferrer">' . self::e($this->t('Open the Blokbay dashboard')) . '</a> ';
            $html .= '<a class="btn btn-default button" id="blokbay-reconnect-button" href="' . self::e($startUrl) . '">' . self::e($this->t('Connect again')) . '</a></p>';

            return $html . '</div>';
        }
        $html .= '<h3 style="margin:0 0 6px">' . self::e($this->t('Connect with Blokbay in one click')) . '</h3>';
        $html .= '<p>' . self::e($this->t('Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.')) . '</p>';
        $html .= '<p>' . $button . '</p>';
        if (!empty($status['express'])) {
            $html .= '<hr style="margin:18px 0"><h3 style="margin:0 0 6px">' . self::e($this->t('Or start with just a wallet')) . '</h3>';
            $html .= '<p>' . self::e($this->t('Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.')) . '</p>';
            $html .= '<form id="blokbay-express-form" method="post" action="' . self::e($express['action']) . '">' . (isset($express['fields']) ? $express['fields'] : '');
            $html .= '<p><label for="blokbay-express-wallet"><strong>' . self::e($this->t('Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)')) . '</strong></label><br>';
            $html .= '<input type="text" class="form-control" id="blokbay-express-wallet" name="blokbay_wallet" placeholder="0x..." maxlength="42" pattern="0x[0-9a-fA-F]{40}" autocomplete="off" spellcheck="false" style="width:100%;max-width:420px"></p>';
            $html .= '<p><label for="blokbay-express-email"><strong>' . self::e($this->t('Email')) . '</strong></label><br>';
            $html .= '<input type="email" class="form-control" id="blokbay-express-email" name="blokbay_email" value="' . self::e(isset($express['email']) ? $express['email'] : '') . '" autocomplete="email" style="width:100%;max-width:420px"></p>';
            $html .= '<p><button type="submit" class="btn btn-default button" id="blokbay-express-button">' . self::e($this->t('Activate')) . '</button></p></form>';
            $html .= '<p style="color:#646970">' . self::e($this->t('Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".')) . '</p>';
        }
        $html .= '<p style="color:#646970" id="blokbay-no-wallet"><strong>' . self::e($this->t('No wallet yet? Create one in 2 minutes.')) . '</strong> ' . self::e($this->t('Do not use the deposit address of an exchange: use a wallet whose keys you hold.')) . ' <a href="' . self::e(self::WALLET_GUIDE) . '" target="_blank" rel="noopener noreferrer">' . self::e($this->t('Which wallet to choose')) . '</a></p>';

        return $html . '</div>';
    }

    /**
     * Title and note of the manual keys section.
     *
     * @return array title, note
     */
    public function advanced()
    {
        return [$this->t('Advanced settings: API keys (for developers)'), $this->t('These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.')];
    }

    /**
     * HTML escaping.
     *
     * @param string $s
     *
     * @return string
     */
    public static function e($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    /**
     * One line of the status panel.
     *
     * @param string $id
     * @param bool $ok
     * @param string $text
     * @param string $label
     * @param string $url
     *
     * @return string
     */
    private function row($id, $ok, $text, $label = '', $url = '')
    {
        $html = '<li id="blokbay-status-' . self::e($id) . '" data-ok="' . ($ok ? '1' : '0') . '" style="display:flex;gap:10px;align-items:flex-start;margin:0;padding:8px 0;border-top:1px solid #f0f0f1;list-style:none">';
        $html .= '<span aria-hidden="true" style="flex:none;width:12px;height:12px;border-radius:50%;margin-top:4px;background:' . ($ok ? '#00a32a' : '#d63638') . '"></span>';
        $html .= '<span>' . self::e($text);
        if ($label !== '' && $url !== '') {
            $external = 0 === strpos($url, $this->base);
            $html .= ' <a href="' . self::e($url) . '"' . ($external ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . self::e($label) . '</a>';
        }

        return $html . '</span></li>';
    }

    /**
     * Status panel around its lines.
     *
     * @param string $rows
     * @param bool $button
     *
     * @return string
     */
    private function panel($rows, $button)
    {
        $html = '<div id="blokbay-status" style="background:#fff;border:1px solid #c3c4c7;padding:14px 20px;max-width:760px;margin:0 0 14px"><h3 style="margin:0 0 8px">' . self::e($this->t('Status')) . '</h3><ul style="margin:0;padding:0">' . $rows . '</ul>';
        if ($button) {
            $html .= '<p style="margin:12px 0 0"><a class="btn btn-default button" id="blokbay-test-payment" href="' . self::e($this->base . '/dashboard/gateway#first-pay') . '" target="_blank" rel="noopener noreferrer">' . self::e($this->t('Make a 1 USD test payment')) . '</a></p>';
        }

        return $html . '</div>';
    }

    /**
     * Checked keys, or the error code of the answer.
     *
     * @param array $res
     *
     * @return array
     */
    private function keysOrError(array $res)
    {
        $keys = self::keys($res);
        if ($keys) {
            return $keys;
        }
        $error = isset($res['error']) && is_string($res['error']) ? preg_replace('/[^a-z_]/', '', strtolower($res['error'])) : '';

        return ['error' => $error !== '' ? $error : 'failed'];
    }

    /**
     * JSON request to Blokbay; '_code' is the HTTP status (0 when Blokbay cannot be reached).
     *
     * @param string $method
     * @param string $path
     * @param array|null $data
     * @param string $secretKey
     *
     * @return array
     */
    private function send($method, $path, $data, $secretKey)
    {
        $headers = ['Accept' => 'application/json'];
        if ($secretKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $secretKey;
        }
        $body = null;
        if (null !== $data) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($data);
        }
        $res = $this->transport
            ? call_user_func($this->transport, $method, $this->base . $path, $headers, $body)
            : self::curl($method, $this->base . $path, $headers, $body);
        $json = json_decode(isset($res['body']) ? (string) $res['body'] : '', true);
        if (!is_array($json)) {
            $json = ['error' => isset($res['code']) && (int) $res['code'] > 0 ? 'bad_response' : 'unreachable'];
        }
        $json['_code'] = isset($res['code']) ? (int) $res['code'] : 0;

        return $json;
    }

    /**
     * Default transport (the platform can pass its own HTTP client instead).
     *
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string|null $body
     *
     * @return array
     */
    private static function curl($method, $url, array $headers, $body)
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if (null !== $body) {
            curl_setopt($c, CURLOPT_POSTFIELDS, $body);
        }
        $out = curl_exec($c);
        $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_close($c);

        return ['code' => $code, 'body' => false === $out ? '' : (string) $out];
    }
}
