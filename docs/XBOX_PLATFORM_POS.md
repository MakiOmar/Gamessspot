# Xbox platform — POS contract (Accounts)

Accounts (`gamessspot`) now sells **Xbox** game accounts alongside PlayStation. This document is the contract POS should use to build Xbox support. PlayStation paths are unchanged.

The system is off unless `XBOX_ENABLED=true` (`config('services.xbox.enabled')`). While it is false, Xbox manager screens, catalog APIs, stock checks, and new sales return 404, and catalog sync marks any already-linked Xbox offers inactive. Existing sell-log rows and undo stay available.

## Vocabulary

| | PlayStation | Xbox |
|---|---|---|
| Console family on `games` | `playstation` | `xbox` |
| Catalog platforms | `ps4`, `ps5` | `xbox` |
| Offers | `primary`, `secondary`, `offline`, `full` | `signin`, `home`, `full` |
| Offline | yes | **no** |

Xbox titles are **separate games** (`games.console_family = xbox`). One game row is never both PS and Xbox.

## Stock model (Accounts-owned)

Inventory lives in Accounts, not POS.

- Table: `xbox_accounts`
- Fresh account: `signin_stock = 1`, `home_stock = 1`
- `is_full` is a feature flag: sellable as full when flag is on and both stocks `> 0`
- Selling full zeros both stocks and clears `is_full`
- Selling sign-in or home also clears `is_full` when stocks are no longer pristine
- Orders store `orders.xbox_account_id` and `sold_item` one of:
  - `xbox_signin_stock`
  - `xbox_home_stock`
  - `xbox_full`

Catalog sync **does not** push quantities. POS must keep calling Accounts stock-check / receive APIs.

## Catalog sync (Accounts → POS)

Same upsert endpoint and item shape as today:

`POST {pos}/api/accounts/catalog/upsert/{businessId}`

```json
{
  "kind": "game",
  "code": "GAME-CODE",
  "items": [
    { "sku": "ACCOUNTS-GAME-123-XBOX-SIGNIN", "name": "Title Signin XBOX", "price": 199.0, "active": true },
    { "sku": "ACCOUNTS-GAME-123-XBOX-HOME", "name": "Title Home XBOX", "price": 149.0, "active": true },
    { "sku": "ACCOUNTS-GAME-123-XBOX-FULL", "name": "Title Full XBOX", "price": 399.0, "active": true }
  ],
  "only_existing": false
}
```

### SKU pattern

`ACCOUNTS-GAME-{gameId}-XBOX-{OFFER}`

Examples:

- `ACCOUNTS-GAME-42-XBOX-SIGNIN`
- `ACCOUNTS-GAME-42-XBOX-HOME`
- `ACCOUNTS-GAME-42-XBOX-FULL`

### Rules POS must accept

- Create/update products for Xbox SKUs without rejecting unknown platform tokens.
- Xbox games never emit PS4/PS5 offers; PS games never emit Xbox offers.
- Accounts stores returned `product_id` / `variation_id` on `game_pos_products` with `platform=xbox` and `offer=signin|home|full`.
- Full price uses `games.full_price` (same column as PS full). Sign-in/home use `xbox_signin_*` / `xbox_home_*`.

## Sale push (Accounts manager → POS)

Existing create-order flow. Line meta includes:

- `platform` = `xbox`
- `type` = `signin` | `home` | `full`
- `_account` / `_password` from `xbox_accounts`
- `_pos_product_id` from the Xbox `game_pos_products` link
- `sku` = Xbox SKU above

## Inbound APIs POS / storefront already call

### Stock check

`POST /api/orders/check_stock`

```json
{ "game_id": 42, "platform": "xbox", "type": "signin" }
```

`type` allowed for Xbox: `signin`, `home`, `full`.

### Allocate account

`POST /api/orders/receive`

Same body shape as PS, with `platform: "xbox"` and `type` in `signin|home|full`. Response still:

```json
{ "account_details": { "email": "...", "password": "..." } }
```

### Catalog listing

`GET /api/games/platform/xbox`

Each game `types` object has `signin`, `home`, `full` (each `{ available, stock, price, status, reason }`). `pos_offers` may include key `xbox`.

### Undo notify

Existing undone endpoint is unchanged. POS must not assume every Accounts line is PS4/PS5.

## POS checklist

1. Accept Xbox SKUs on catalog upsert (no platform allow-list that only has `ps4`/`ps5`).
2. Map UI labels for Sign-in / Home / Full when showing Xbox products.
3. Sale create / product lookup must resolve Xbox-linked `product_id` / `variation_id`.
4. Do **not** require offline for Xbox.
5. Regression-check existing PS4/PS5 catalog and sale flows.

## What Accounts created (summary)

- `games.console_family`, Xbox price/status/image columns
- `xbox_accounts` inventory table
- `orders.xbox_account_id`
- `special_prices.xbox_signin_price` / `xbox_home_price`
- POS catalog offers for `xbox` × `signin|home|full`
- Manager sell UI + Xbox accounts CRUD
- Storefront platform API `xbox`
