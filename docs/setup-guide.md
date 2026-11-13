# Start taking payments with your bank's terminal in 10 minutes

Cobro Redsys connects your Craft Commerce shop to the Redsys virtual terminal (TPV Virtual) your Spanish bank already gave you. Your customer pays by card or Bizum on Redsys's secure page, comes back to your shop, and the money lands in your own bank account. No new payment provider and no middleman.

This guide is the same one you'll find in the control panel, under **Cobro Redsys → Setup**. There, each step ticks itself when it's done.

*La guía en español: [guia-configuracion.md](guia-configuracion.md).*

## Before you start

- Craft CMS 5.6 or later and Craft Commerce 5.3 or later, on PHP 8.2 or later.
- Install the plugin from the Craft Plugin Store, or with Composer:

  ```
  composer require facilo/cobro-redsys
  php craft plugin/install cobro-redsys
  ```

- Create the gateway in **Commerce → Settings → Gateways → New gateway** and choose **Redsys (card and Bizum)**.

## 1. Your terminal details

Your bank gave you three details when you signed up for the virtual terminal: merchant code (FUC), terminal number and secret key. If you can't find them, sign in to the Redsys portal (https://canales.redsys.es) with the user your bank gave you, or ask your branch.

| Field | What to enter |
|---|---|
| Merchant code (FUC) | 9 digits. It's in your bank's welcome email or in the Redsys portal, under Comercio. |
| Terminal | Usually 1. |
| Secret encryption key | The 32-character key from the Redsys portal, where it shows as the SHA-256 key (Administración → Comercio → Ver clave). |

Keep the key in an environment variable and enter its name in the field, such as `$REDSYS_KEY`. That way it stays out of project config and your repository:

```
# .env
REDSYS_FUC=999008881
REDSYS_TERMINAL=1
REDSYS_KEY=your-32-character-key
```

Don't have the details yet? Switch on **Use Redsys’s test terminal** and carry on. It fills in Redsys's public test details, and no payment is real.

## 2. Settings in your bank's portal

In the Redsys portal, under **Comercio**, switch on:

- **Notificación online:** Sí (HTTP).
- **Parámetros en las URLs:** Sí.

You don't need to paste any URL: the shop sends it with every payment. The guide in the control panel shows the address Redsys will notify, with a copy button, and checks it can be reached from the internet.

If your shop runs on `localhost`, a `.test`, `.local` or `ddev.site` domain, or behind a server password, Redsys can't reach it. Test payments still work, but they're confirmed only when the customer comes back to the shop.

## 3. Test payment

Click **Make a test payment (€1.00)** in the guide and pay on the Redsys page with this test card:

- Card **4548 8100 0000 0003**, expiry **12/49**, CVV **123**.

When Redsys's signed notification arrives, the guide ticks **Test payment received ✓** and the order is paid. Test payments carry the note "Test: no money was taken".

**Safe test mode.** While the gateway is in test mode, on your live site only people with the "Try Redsys payments in test mode on the live site" permission can see it. Your customers can't pay into a test terminal by mistake, and the control panel shows the banner "Redsys is in test mode: your customers can't pay with it".

## 4. Bizum (Pro)

Bizum doesn't come switched on in the terminal: your bank turns it on, usually for free and within a few days. In the guide, click **Copy email for your bank**. The text already includes your business name, FUC and terminal:

> **Subject:** Request to enable Bizum on our virtual terminal
>
> Hello,
>
> We are {your business}, with merchant code (FUC) {fuc} and terminal {terminal}. We want to offer Bizum as a payment method in our online shop, which uses the Redsys virtual terminal by redirection.
>
> Could you switch Bizum on for this terminal and let us know when it will be available, the limit per payment and the fee you will charge?
>
> Thank you,
> {your name}

Spanish banks answer faster in Spanish: the guide copies the Spanish version when the control panel is in Spanish, and it's also in the [Spanish guide](guia-configuracion.md#4-bizum-pro).

When your bank confirms it's on, tick **My bank has switched it on** and click **Add Bizum as a payment option**. This creates a second gateway with the same terminal details. Try it with **Make a test payment with Bizum (€1.00)**:

- Phone **700000000**, PIN **1234**, SMS code **123456**.

In Lite, this step explains that Bizum is in Pro. You can try Pro for free on your local environment.

## 5. Refunds (Pro)

With Pro, refund from the order in Craft, in full or in part, card or Bizum. Refund your test payment to check it works. In Lite, refund from your bank's portal.

**Hold now, charge later (Pro).** In the gateway, choose **Operation: Hold and charge later**. The amount is held on the customer's card for up to 30 days. Charge it with **Capture** on the order when you ship, in full or in part, or click **Release hold** if you won't charge it.

## 6. Go live

Before you click **Go live**, the guide checks:

- Real key entered.
- Environment: Live.
- Notification received on a test payment.
- A real €1 payment and its refund.

To go live, set the environment to **Live**, switch off the test terminal and enter your real key. Redsys uses different keys for test and live: you'll find both in the portal.

## When a payment fails

Every failed payment shows its reason on the order in plain words, such as "Card expired" or "Currency not accepted by your terminal", next to the Redsys code. Your customer sees a friendly message that reveals nothing about their card, and can try again or choose another payment method. With Pro, **Copy payment link** on a failed order gives you a link your customer can use to pay that same order.

## Permissions

- **Manage Cobro Redsys:** settings and guide.
- **Try Redsys payments in test mode on the live site:** see the gateway while it's in test mode on a live site.
- **See the payments dashboard:** Pro's dashboard of what was taken, what failed and what was refunded.

## Your data

Your shop never sees card data: customers type it only on the Redsys page. Cobro Redsys sends no data to Facilo or anyone other than Redsys. It keeps a record of every payment, refund and hold, which you can clear from **Utilities** after the period you choose (6 years by default, as Spanish law asks for accounting records).

## Help

Email us at support@facilo.es.
