=== Capturable Video for WooCommerce ===
Contributors: capturable
Tags: woocommerce, ai, product video, product photography, video generation
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate AI product placement photos and product videos for your WooCommerce catalog with Capturable.

== Description ==

Capturable Video for WooCommerce connects your store to [Capturable](https://capturable.ai), the AI video studio. Generate professional product media straight from the product editor:

* **Product placement photos** — your real product photo is used as an AI reference, so the actual product appears in styled lifestyle scenes. Finished photos are added to the product gallery automatically.
* **Product videos** — a one-click, multi-scene product showcase video rendered by Capturable's continuity pipeline. Videos attach to the product and can be displayed with the `[capturable_video]` shortcode or auto-embedded on the product page.
* **Bulk generation** — select products on the products list and generate videos for all of them.
* **Prompt templates** — store-wide defaults with `{product_title}` tokens, editable per generation.

= How billing works =

This plugin is free and open source. Generation runs on your own Capturable account — sign up free on the **Capturable Connect** plan, create an API key, and paste it into the plugin settings. On the free Connect plan, photos and videos are generated with Capturable's flagship **Capturable Gen 2** models and paid per-generation from credits you purchase on capturable.ai. Pro and higher plans additionally unlock partner models (GPT Image and others). All costs are billed by Capturable in USD — nothing is charged through WordPress.

Free-plan access to Capturable Gen 2 requires a verified email address that stays subscribed to Capturable emails, and is subject to weekly generation allowances on your plan. If a generation is declined for one of these reasons, the plugin shows the exact reason returned by the API; verify or resubscribe your email at capturable.ai, or upgrade for higher limits.

= External service =

This plugin sends product images and prompts to the Capturable API (api.capturable.ai) to perform generation. See the [Capturable terms](https://capturable.ai/terms) and [privacy policy](https://capturable.ai/privacy).

== Installation ==

1. Install and activate the plugin (WooCommerce 8.0+ required).
2. Sign up free at capturable.ai (Capturable Connect plan) or use an existing account.
3. Create an API key at capturable.ai → Settings → API Keys.
4. Paste the key under Capturable → Settings and click "Test connection" on the dashboard.
5. Open any product and use the "Capturable AI Media" box to generate photos or a video.

== Frequently Asked Questions ==

= Do I need a Capturable account? =

Yes, but it's free to start. The Capturable Connect plan costs $0/month and generates with the flagship Capturable Gen 2 models; you only pay for the credits each generation uses. Keep your account email verified and subscribed to Capturable emails to retain free-plan generation access. Pro and higher plans unlock partner models and higher limits. Sign up at capturable.ai.

= Which AI models are used? =

On the free Connect plan, everything renders with Capturable Gen 2 (Capturable's own flagship image and video models, on Capturable GPUs). On Pro and higher, you can also choose partner models — the plugin's model dropdown shows exactly what your plan includes.

= Where do generated files live? =

Finished photos and videos are downloaded into your WordPress media library and attached to the product. They are yours — the plugin never hotlinks Capturable URLs on your storefront.

= How long does generation take? =

Photos typically take under a minute. Videos render scene-by-scene and can take several minutes. The plugin polls in the background and attaches results automatically.

= Does this work with product variations? =

Version 1.0 generates media for the parent product image. Per-variation media is on the roadmap.

== Screenshots ==

1. Capturable AI Media box on the product editor
2. Settings page with prompt templates
3. Generated video embedded on a product page

== Changelog ==

= 1.0.0 =
* Initial release: product placement photos, quick product videos, bulk generation, shortcode + auto-embed, background polling.
