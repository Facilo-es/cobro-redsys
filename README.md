# Cobro Redsys: card and Bizum payments through your own bank's terminal

**More info:** https://facilo.es/proyectos/cobro-redsys/

Take card and Bizum payments in your Craft Commerce shop with the Redsys virtual terminal (TPV Virtual) your Spanish bank already gave you. No new payment provider, no extra middleman fees, and the money lands in your own bank account.

*Cobra con tarjeta y Bizum en tu tienda Craft usando el TPV de tu banco: sin cambiar de banco, sin intermediarios y con el dinero en tu cuenta.*

- Customers pay on their bank's secure Redsys page, with 3-D Secure, in their own language
- Bizum: customers pay with their phone in seconds (Pro)
- Refund in full or in part from the Craft order, card or Bizum (Pro)
- Hold now, charge when you ship (Pro)
- A setup guide gets you from "I have a terminal" to a test payment in 10 minutes, with a ready-made email asking your bank to switch on Bizum
- Test mode with a safety lock, so a shop never goes live by mistake
- Plain-language reasons for every failed payment, and a payments dashboard (Pro)
- Your shop never sees card data

> **Bizum status:** Bizum is built to Redsys's specification and covered by automated tests, but not yet confirmed with a payment on a live terminal. Pro comes with Craft's 30-day refund, so you can try it on your own terminal without risk.

Works with Spanish banks on Redsys (formerly Sermepa / Servired), such as CaixaBank, Santander, BBVA and Sabadell.

## Editions

- **Lite** (free): card payments with one terminal, notifications, test mode and the setup guide.
- **Pro**: adds Bizum, refunds, holds, several terminals and sites, the retry link and the payments dashboard.

## Requirements

Craft CMS 5.6 or later, Craft Commerce 5.3 or later, PHP 8.2 or later.

## Install

Install it from the Craft Plugin Store, or with Composer:

```
composer require facilo/cobro-redsys
php craft plugin/install cobro-redsys
```

Then open **Cobro Redsys → Setup** in the control panel, or read the [setup guide](docs/setup-guide.md) ([en español](docs/guia-configuracion.md)).

## Support

Email support@facilo.es, or open an issue on GitHub. For security problems, see [SECURITY.md](SECURITY.md).

Made by [Facilo](https://facilo.es/).
