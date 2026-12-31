# Blokbay – Decentralized Crypto Payment Gateway for EC-CUBE (USDT, USDC)

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

Accept USDT, USDC, ETH, BTC and SOL in your EC-CUBE shop. At checkout the customer is sent to the secure Blokbay payment
page, pays from their wallet or an exchange, and the money goes straight to your own wallet. Blokbay never holds your funds.

Coins and networks on the payment page: USDT and USDC on Ethereum, BNB Smart Chain, Arbitrum, Polygon and Solana; USDC on Base;
ETH on Ethereum, Base and Arbitrum; SOL on Solana; Bitcoin (from the equivalent of 100 USD). The customer pays from a connected
wallet, or by address and QR code from any wallet or exchange, and can change coin and network before paying.

Pricing: 1% of each payment, withheld automatically. No monthly fee, no setup fee.
Japanese instructions: README.ja.md

## Requirements

- EC-CUBE 4.2 or 4.3 (plugin code `BlokbayPayment`).
- Shop currency (`ECCUBE_CURRENCY` in `.env`): JPY, USD, EUR, GBP, CHF, CAD, AUD, SGD, HKD or AED. The order total is sent
  in the shop currency (JPY without decimals) and the customer pays in crypto at the current public exchange rate, locked
  when the customer chooses the coin. With another currency the payment method stays hidden at checkout and the settings
  page shows a warning.
- A public https address for the webhook.

## Install

1. Admin: Owner's Store > Plugin > Installed plugins > upload the file `blokbay-eccube.zip`
   (or from the command line: `bin/console eccube:plugin:install --path=blokbay-eccube.zip`).
2. Enable "Blokbay crypto payments" (`bin/console eccube:plugin:enable --code=BlokbayPayment`).
3. Open the plugin settings (Owner's Store > Plugin > Installed plugins > Blokbay > settings icon) and click **Connect with Blokbay**
   (or enter a wallet address and your email to start without an account): the keys and the webhook are set up for you.
4. Only if you prefer to do it by hand: in "Advanced settings" paste the secret key, the public key and the webhook signing secret from the
   Blokbay dashboard (Payments from your site), and set the webhook URL `https://your-shop/blokbay_payment/webhook` there.
5. The method "Crypto (Blokbay)" is added to every delivery method. You can change this in Settings > Shop settings > Delivery methods.

## Optional chat button (since 1.4.0)
Off by default. At the end of the plugin's settings page write your @nickname and turn the button on: your store shows a plain link that opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your customers sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. No script and no request from your site; never on the cart and checkout pages.

## How it works

- The order goes to "Pending payment" (決済処理中) and the customer is redirected to the Blokbay payment page.
- A signed `payment.paid` webhook (header `Blokbay-Signature: t=<unix>,v1=<HMAC-SHA256>`) marks the order "Paid" (入金済み).
  The amount and the currency must match the order, otherwise the order is not marked as paid and a note is added.
- When the customer comes back the plugin asks the API for the status, so the order is right even if the webhook is late.
  Still pending: the order is placed as "New" (新規受付) and the webhook marks it paid later.
- `payment.expired` cancels the order only if that payment is still the current one: an old attempt never cancels a new one.
- A payment that arrives after the expiry reopens the cancelled order and marks it paid (the funds are already in your wallet);
  check the stock, as written in the shop memo of the order.
- Cancel on the payment page, or an error while creating the payment: the stock is released and the cart is kept.
- The same event delivered twice changes nothing. Payments are created with an Idempotency-Key per order, amount and attempt.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

## Support

mail@blokbay.com, documentation https://blokbay.com/docs/api

## Changelog
- 1.4.0: optional chat button (Blokbay Chat), off by default. Payments are unchanged.

- 1.3.0: **Connect with Blokbay** (one click: sign in, confirm the wallet, come back: the keys and the webhook are set up for you), start with just a wallet and an email, status panel, API keys by hand in "Advanced settings". Administrators only, CSRF token, one-time state, PKCE. The plugin keeps the account email, the date of the last signed event and the coins in its own small table `plg_blokbay_payment_connect`, created the first time it is needed (no change to the settings table).
- 1.2.0: updated texts (USDT, USDC, ETH, BTC and SOL; payment from a wallet or an exchange). No change to how the plugin works.
- 1.1.0: shop currencies JPY, USD, EUR, GBP, CHF, CAD, AUD, SGD, HKD and AED.

License: MIT. Author: Blokbay.
