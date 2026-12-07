# GardeshPay for WooCommerce

Official **WooCommerce** payment gateway for the [**GardeshPay Merchant API**](https://github.com/motahhareh-nekoozad/gardeshpay-woocommerce).

```text
create → redirect buyer → verify before fulfill
```

Embedded PHP client (no Composer): HMAC helpers + `createPayment` / `verifyPayment` / `getPayment`, aligned with the [Node SDK](https://github.com/motahhareh-nekoozad/gardeshpay-node-sdk).

> **Server-side only.** Store **API Key** and **HMAC Secret** in WooCommerce settings — never in theme or browser JavaScript.

---

## Install (zip)

1. Download or clone this repository.
2. Zip the `gardeshpay-woocommerce` folder (the zip root must contain `gardeshpay-woocommerce.php`).
3. In WordPress: **Plugins → Add New → Upload Plugin** → choose the zip → **Install Now** → **Activate**.
4. **WooCommerce → Settings → Payments → GardeshPay**:
   - **API Key** (`pk_…`)
   - **HMAC Secret**
   - **Base URL** — must include `/v1`, e.g. `https://api.example.com/v1`

Get keys from the merchant portal when your gateway is **ACTIVE**.

---

## Currency (amount in Rials)

GardeshPay expects **`amountRial`** as an integer in Iranian Rials.

| WooCommerce currency | Plugin behavior |
|----------------------|-----------------|
| **IRR** | Order total sent as Rials (rounded integer) |
| **IRT** / **TOMAN** | Total × **10** (Toman → Rial) |
| **Other** | Total rounded as-is — **you** must ensure the store amount already represents Rials or add a conversion filter |

---

## Payment flow

```text
Checkout              Plugin / API                    Buyer
   |-- select GardeshPay --> POST /v1/payments -------->|
   |<-- paymentId + URLs ---|                          |
   |-------- redirect startPayUrl / checkoutUrl -------->|
   |                         |<-- pay at bank ---------|
   |<-- returnUrl (wc-api) ---|                          |
   |-- POST .../verify ------>|                          |
   |<-- SUCCEEDED / … --------|                          |
   |-- order complete --------|                          |
```

Return URL uses `?wc-api=gardeshpay_return` with signed order key. Fulfill **only** when verify returns `status === "SUCCEEDED"`.

---

## Auth (HMAC)

Every Merchant API request is signed as:

```text
METHOD\nPATH?QUERY\nTIMESTAMP\nNONCE\nSHA256_HEX(body)
X-Signature = Base64(HMAC-SHA256(hmacSecret, canonical))
```

Headers:

- `X-Api-Key`
- `X-Timestamp` (unix seconds)
- `X-Nonce` (`n-{uuid}`)
- `X-Signature`
- `Idempotency-Key` on create and verify

**Signing path** includes `/v1` (e.g. `/v1/payments`) even though **Base URL** already ends with `/v1` — request URL is `baseUrl + /payments`.

Implementation: `includes/class-gardeshpay-hmac.php`, `includes/class-gardeshpay-client.php`.

---

## Endpoints used

| Call | HTTP | Notes |
|------|------|--------|
| Create | `POST /payments` | `orderRef`, `amountRial`, `returnUrl`, optional `description`, `customerMobile`, `customerFullName` |
| Verify | `POST /payments/{id}/verify` | Empty body; idempotent |
| Status | `GET /payments/{id}` | Optional read; not a substitute for verify before fulfill |

Responses may wrap fields in `{ "data": { ... } }` (`paymentId`, `checkoutUrl`, `startPayUrl`, `status`).

---

## Security checklist

- [ ] HTTPS for site and return URL
- [ ] Treat return query parameters as hints only
- [ ] Complete WooCommerce orders only after verify → **`SUCCEEDED`**
- [ ] Keep API key and HMAC secret out of git and frontend code
- [ ] Use unique `orderRef` per payment attempt

---

## Uninstall

`uninstall.php` keeps gateway settings unless you set filter `gardeshpay_wc_delete_settings_on_uninstall` to `true`.

---

## License

MIT © 2026 GardeshPay / PayGate365