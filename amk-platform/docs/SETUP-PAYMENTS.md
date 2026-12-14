# Setting up payments — AMK English Tutoring Platform

Designed & developed by OROGO ADVERTISING.

Everything here uses **free** plugins. You only pay the normal per-payment fees charged by Stripe and PayPal.

At checkout your customers will see exactly two choices:

1. **Card, Apple Pay, Google Pay or Klarna (Stripe)**
2. **PayPal**

Klarna is offered for one-off purchases only (resources and masterclasses). The monthly membership is always paid by card or wallet, because only those can be charged again each month.

---

## 1. Before you start

- Make sure these plugins are installed and active (Plugins → Installed plugins):
  WooCommerce · WooCommerce Stripe Payment Gateway · WooCommerce PayPal Payments · Subscriptions for WooCommerce (WP Swings) · Elementor · theme: Hello Elementor.
- Run **AMK → Setup → Run full website setup** once. It sets the shop to the UK and pounds (£), turns off bank transfer / cheque / cash on delivery, and creates the membership product.
- Your website must use **https://** before you take live payments. AMK shows a warning in the dashboard if it does not.

## 2. Stripe (cards, Apple Pay, Google Pay, Klarna)

1. Go to **WooCommerce → Settings → Payments → Stripe** and click **Connect with Stripe** (or *Create account*). Follow Stripe's screens and come back.
2. Start in **Test mode**. Make a test purchase with card `4242 4242 4242 4242`, any future date, any CVC.
3. In the Stripe settings tick **Apple Pay / Google Pay** (Express checkout) and, under payment methods, **Klarna**.
   - Apple Pay needs your domain verified — Stripe does this automatically when you connect.
   - Klarna only shows when the basket is in £ and the customer is in the UK.
4. When test purchases work, switch **Test mode off** and make one small real purchase, then refund it.

AMK → What's left to do ticks "Connect Stripe" by itself when live keys are saved.

## 3. PayPal

1. Go to **WooCommerce → Settings → Payments → PayPal** and click **Connect to PayPal**. Log in with your PayPal **Business** account.
2. Turn **off** the extra buttons PayPal offers (Pay Later messaging, card fields, Venmo) if you want the checkout to show PayPal only once — card payments are already handled by Stripe.
3. Test with a PayPal sandbox account first (PayPal's settings have a *Sandbox* switch).

AMK → What's left to do ticks "Connect PayPal" by itself once PayPal reports it is connected.

## 4. Monthly membership (£49.00 a month)

Two ways to run the monthly payment. Choose one in **AMK → Settings → Payments and subscriptions → Subscription system**.

### Option A (default): Subscriptions for WooCommerce by WP Swings — free plugin

- Nothing else to set up. The product **AMK Student Membership** (WooCommerce → Products, hidden from the shop) is a monthly subscription with **no sign-up fee**.
- When a parent pays, the student account becomes **Student** at once. If a renewal fails or the membership is cancelled, student access is removed (after the grace period in AMK → Settings, if you set one).
- Renewals are charged with the saved Stripe card. Customers manage or cancel from **My account → Subscriptions**.
- AMK checks every account once a day as a safety net.

### Option B: Built-in Stripe Billing — no subscription plugin

Use this only if you prefer Stripe to run the monthly billing (Stripe charges a small Billing fee per payment).

1. In Stripe: **Product catalogue → Add product** → "AMK Student Membership", recurring, £49.00 monthly. Copy the **Price ID** (`price_…`).
2. In Stripe: **Developers → API keys** → copy the **Secret key** (`sk_live_…`, or `sk_test_…` while testing).
3. In Stripe: **Developers → Webhooks → Add endpoint**
   - URL: shown in AMK → Settings under the webhook field (it ends in `/wp-json/amk/v1/stripe-webhook`)
   - Events: `checkout.session.completed`, `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.paid`, `invoice.payment_failed`
   - Copy the **Signing secret** (`whsec_…`).
4. Paste the three values into AMK → Settings and choose **Built-in Stripe Billing**.
5. "Join now" buttons then go to Stripe's own secure checkout. Customers manage their membership through Stripe's customer portal (link in their dashboard).

Every webhook is checked against the signing secret; anything unsigned or older than five minutes is ignored.

## 5. Termly and annual plans (optional)

Setup also creates **termly** and **annual** membership products as **Drafts** with no price. To offer them: open the product, set the price, check the billing period, publish, and add a button pointing to `/?amk_join=PRODUCT_ID` (or use the product's add-to-basket link).

## 6. Manual enrolment (paid another way)

If a family pays by bank transfer or cash: **Users → edit the student → AMK student access → Enrolled manually**, and set an **end date**. Access stops automatically after that date.

## 7. VAT

AMK leaves "prices include VAT" off and no tax is charged, which suits a business that is **not VAT-registered**. If you register for VAT, turn on **AMK → Settings → Shop → VAT registered**, then check WooCommerce → Settings → Tax with your accountant.

## 8. Checklist before going live

- [ ] Test purchase of a free resource, a premium resource and a masterclass place
- [ ] Test monthly membership: the account becomes Student, paid courses unlock
- [ ] Cancel the test membership: access is removed
- [ ] Order and download emails arrive (AMK → Email delivery → Send a test email)
- [ ] Stripe and PayPal switched to live mode
