![SmsJambo SMS for WooCommerce](.wordpress-org/banner-1544x500.png)

# SmsJambo SMS for WooCommerce

Send order SMS to your customers in Uganda through [SmsJambo](https://smsjambo.com), straight from WooCommerce.

- **SMS to customers** when an order becomes Processing, Completed, On hold, Cancelled, Refunded, Failed or a custom status. Each status has its own message and on/off switch.
- **New order alerts** to the shop's own numbers, once per order.
- **Send SMS** box on every order page; every SMS and every failure is written to the order notes.
- Placeholders such as `{first_name}`, `{order_number}`, `{order_total}` and `{shop_name}`, with a live character and SMS counter.
- Balance check and test SMS on the settings page.
- Sent in the background with WooCommerce's Action Scheduler, so checkout never waits. Each message carries a retry key, so SmsJambo never sends or charges it twice.
- Works with HPOS (order tables) and the block checkout.

## Setup

1. Install and activate the plugin (WooCommerce must be active).
2. **WooCommerce → Settings → SmsJambo SMS**: tick **Enable**, paste your API key from SmsJambo → Developers, save.
3. Click **Check connection and balance**, then choose which order statuses send an SMS.

## Development

The tests run the plugin's own code against a small stand-in for WordPress and WooCommerce, so no site is needed:

```bash
php tests/run.php
```

The wordpress.org listing text is in `readme.txt`.

## License

GPL-2.0-or-later
