# Next Load (parked package)

Gift-card wholesaler integration for the Accounts app. **Not installed** by default — the app sells local codes only until you require this package again.

## Restore

In the Accounts app root `composer.json`:

1. Add a path repository:

```json
"repositories": [
    { "type": "path", "url": "packages/next-load" }
]
```

2. Require the package:

```bash
composer require gamessspot/next-load:@dev
```

3. Set env credentials (`NEXTLOAD_*`) and `NEXTLOAD_ENABLED=true` (see [README.NEXTLOAD.md](README.NEXTLOAD.md)).

4. Optionally re-enable the Gift Cards → **Next Load Supplier** AdminLTE menu entry (`manage-next-load`) and the Settings → Next Load exchange-rate tab.

Laravel package discovery loads `GamesSpot\NextLoad\NextLoadServiceProvider`, which:

- Binds `App\Contracts\GiftCardSupplier` → `NextLoadGiftCardSupplier` (sales + stock)
- Registers manager routes, diagnostics, views, and `nextload:*` schedule/commands

## Park again

```bash
composer remove gamessspot/next-load
```

Database tables, category links, and historical `source=next_load` cards stay; open supplier orders stop polling until the package is required again.
