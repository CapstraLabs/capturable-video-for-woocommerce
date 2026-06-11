# Capturable Video for WooCommerce

Open-source WordPress plugin that generates **AI product placement photos** and **product videos** for WooCommerce products via the [Capturable Integrations API](https://api.capturable.ai/v1/integrations/openapi.json).

The plugin is a thin client — all generation, billing, and storage of intermediate assets happens on the merchant's own Capturable account (API key auth). The free **Capturable Connect** plan generates with the flagship Capturable Gen 2 models (credits purchased on capturable.ai); Pro+ additionally unlocks partner models.

## Features

- **Placement photos**: the product's featured image is sent as a model reference (`POST /images/product-shot`), so the real product appears in styled scenes. Outputs are sideloaded into the media library and appended to the product gallery.
- **Product videos**: one-click quick pipeline (`ingest-url` → `branding/from-image` → `videos/quick`), polled via WP-Cron, final clip attached to the product.
- **Bulk video generation** from the products list.
- `[capturable_video product_id="123"]` shortcode + optional auto-embed on single product pages.
- Prompt templates with `{product_title}` / `{product_description}` tokens.
- Clean uninstall (options, post meta, cron) — Capturable-side data is untouched.

## Requirements

- WordPress 6.2+, WooCommerce 8.0+, PHP 7.4+
- A Capturable API key (`aicl_…`) from capturable.ai → Settings → API Keys (free Connect plan or any paid plan)

## Development

```bash
# Unit tests (pure logic, no WordPress install required)
php tests/run-tests.php

# Syntax check
find . -name "*.php" -exec php -l {} \;
```

API reference: the plugin talks only to the public [Capturable Integrations API](https://api.capturable.ai/v1/integrations/openapi.json) — no provider keys or business logic live in this repo.

## License

GPLv2 or later.
