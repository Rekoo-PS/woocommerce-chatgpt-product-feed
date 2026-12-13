# ChatGPT Product Feed for WooCommerce

Developed by [Arkan Studio](https://arkan-studio.com/).

Choose which WooCommerce products appear in a hosted ChatGPT product feed. Each simple product and each variation starts pending. Approving a size or color leaves the other variations pending.

**[Download the WordPress plugin ZIP](https://github.com/Rekoo-PS/woocommerce-chatgpt-product-feed/releases/latest/download/arkan-gpt-products.zip)** · [Releases](https://github.com/Rekoo-PS/woocommerce-chatgpt-product-feed/releases) · [Report an issue](https://github.com/Rekoo-PS/woocommerce-chatgpt-product-feed/issues)

This independent community plugin runs on your WordPress site. It requires WooCommerce, PHP 8.2 or newer with zlib, WordPress 6.5 or newer, and HTTPS. No OpenAI API key is needed. The plugin does not place orders or send the catalog to OpenAI. You configure the hosted file in your own Business Hub account.

## Install and review

Upgrading from Arkan GPT Products? The ZIP filename and plugin folder stay the same so WordPress can replace the existing installation without losing settings or approvals.

1. Download **arkan-gpt-products.zip** from Releases. The GitHub source archive includes development files. Use the plugin ZIP for WordPress.
2. In WordPress, open **Plugins → Add New → Upload Plugin**, install the ZIP and activate it.
3. Open **WooCommerce → ChatGPT Feed → Feed settings**. Confirm the seller, brand, store country and target countries. A fresh installation uses the site name and WooCommerce base country as starting values. Leave the public feed off for now.
4. Filter by category or search by name, SKU or ID. Open **Preview & edit** to adjust feed-only fields. If all descriptions are empty, the exported title doubles as the description.
5. Select the items you want and click **Approve selected**. Review **Build history and blocked items**, then download and inspect the gzip file. Check each price against the public store, especially for tax, wholesale or quantity-based pricing.
6. Enable **Publish the approved feed at the public URL** and save. Copy the URL and test it while signed out. Anyone with the URL can download the approved data, so use public images and descriptions only.
7. In ChatGPT Business Hub, choose **Use a hosted URL** and paste the URL. Confirm market eligibility and check the import results. [OpenAI feed guide](https://developers.openai.com/commerce/guides/submit-product-feeds) · [Product schema](https://developers.openai.com/commerce/specs/file-upload/products)

## What happens after approval?

The plugin exports UTF-8 JSON Lines compressed with gzip at `/chatgpt-products.jsonl.gz`. WooCommerce changes schedule a rebuild via WP-Cron. A daily rebuild provides a fallback. The receiving service refreshes on its own schedule.

Approvals follow WooCommerce IDs. New variations require separate approval. **Exclude selected** or **Return to pending** removes items from future exports without deleting products from the store. Previously downloaded copies may persist. Approved items with missing required data can return automatically when corrected.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| 404 | Enable the public URL and make sure requests for the gzip path reach WordPress. |
| 503 | A rebuild is pending. Try **Rebuild file** and check WP-Cron. |
| Empty file | Check the exported count, approval state, visibility, image and price. |
| Stale data | Exclude the path from page and CDN caches. Check the last build time and the importer schedule. |

The plugin builds the snapshot in memory. Test large catalogs on staging. See the [operator notes](arkan-gpt-products/README.txt) for pricing, scheduling and translation details. Import acceptance and visibility in ChatGPT depend on the receiving service.

## Development

Run `php tests/catalog.php` for standalone tests using simulated WooCommerce objects, `node --check arkan-gpt-products/catalog.js` for JavaScript syntax and `node build.mjs` to regenerate the English translation template. Package only the `arkan-gpt-products/` directory, retaining its top-level folder. Test against a staging store before production use.

Please remove customer data, access tokens and private URLs from issue reports.

## License

Copyright 2026 Rekoo-PS. Licensed under the [GNU General Public License](LICENSE), version 2 or any later version (GPL-2.0-or-later).
