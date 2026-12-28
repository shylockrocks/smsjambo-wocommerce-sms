=== SmsJambo SMS for WooCommerce ===
Contributors: shylockrocks
Tags: sms, woocommerce, uganda, order notifications, bulk sms
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send order SMS to your customers in Uganda through SmsJambo: order received, completed, cancelled and more, plus new order alerts to your staff.

== Description ==

Keep your customers informed by SMS at every step of their order, using your own [SmsJambo](https://smsjambo.com) account.

* **SMS to customers** when an order becomes Processing, Completed, On hold, Cancelled, Refunded or Failed, or reaches a custom status added by another plugin. Each status has its own message, and you choose which ones send.
* **New order alerts** to you or your staff, once per order.
* **Send an SMS from any order**, with a box on the order page. A copy is kept in the order notes.
* **Your own words**: use {first_name}, {order_number}, {order_total}, {shop_name} and more in each message, with a live character and SMS count.
* **Check your balance and send a test SMS** from the settings page.
* **Never slows down checkout**: messages are sent in the background with WooCommerce's own scheduler.
* **Sent once, even on a retry**: every message carries a retry key, so a dropped connection never sends or charges twice.
* Every SMS, and every failure with the reason, is written to the order notes.
* Works with WooCommerce's order tables (HPOS) and the block checkout.

Phone numbers can be in any common form, such as 0772 123 456, 772123456 or +256 772 123 456. SmsJambo sends to Ugandan numbers.

= What you need =

* A SmsJambo account with some balance. Sign up at [wave.smsjambo.com](https://wave.smsjambo.com).
* Your SmsJambo API key, from SmsJambo → Developers.

== External services ==

This plugin connects to the SmsJambo SMS API (https://wave.smsjambo.com/api/v1, or another address your SmsJambo partner gives you) to send SMS and to check your SmsJambo balance.

* **When:** when an order reaches a status you have switched on, when a new order alert is due, when you send an SMS from an order, and when you click "Check connection and balance" or "Send test SMS".
* **What is sent:** your SmsJambo API key, the phone numbers (the order's billing phone, or the shop numbers you entered for alerts) and the message text, which can include the details you put in it, such as the customer's name and the order number and total.
* **Nothing is sent** until you enter an API key and enable the plugin.

SmsJambo is run by SmsJambo, Uganda. [Terms of Service](https://wave.smsjambo.com/terms) · [Privacy Policy](https://wave.smsjambo.com/privacy)

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. Go to **WooCommerce → Settings → SmsJambo SMS**.
3. Tick **Enable**, paste your **API key** and save.
4. Click **Check connection and balance**. Your SmsJambo balance appears.
5. Choose which order statuses send an SMS and adjust the messages. Processing and Completed are on to start with.
6. Optionally, switch on new order alerts and enter your staff's numbers.

== Frequently Asked Questions ==

= How much does an SMS cost? =

Messages are charged to your SmsJambo balance at your SmsJambo price. One SMS holds 160 characters; a longer message is sent as several parts and charged as several SMS. The counter under each message shows how many.

= Can I send to numbers outside Uganda? =

No. SmsJambo sends to Ugandan numbers. An order with a foreign phone number gets an order note saying the SMS was not sent.

= What if an SMS fails? =

The order notes say why, for example "Insufficient balance" or "the order has no phone number". Failures are also written to WooCommerce → Status → Logs (source "smsjambo").

= Which sender name do customers see? =

Your SmsJambo account's sender ID. Ask SmsJambo to register your business name as a sender ID.

= Where is my API key stored? =

In your WordPress database, like other WooCommerce payment and shipping keys. It is never printed back into the settings page, and deleting the plugin removes it.

== Screenshots ==

1. Settings: connection, balance check, test SMS and the message for each order status.
2. The Send SMS box on an order, and the order notes it leaves.

== Changelog ==

= 1.0.0 =
* First release: SMS on order status changes, new order alerts, SMS from an order, balance check and test SMS.
