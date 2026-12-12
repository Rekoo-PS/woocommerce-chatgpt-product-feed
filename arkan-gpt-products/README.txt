Arkan GPT Products 1.1.0
Requires PHP 8.2+, zlib and active WooCommerce.

Install the ZIP in Plugins > Add New > Upload Plugin, activate it and open WooCommerce > GPT Products. Managers with manage_woocommerce can review the catalog. No setup in UltimatePOS is needed.

Review
New simple products and individual variations start pending. Search by SKU, ID or title, filter by category, then select individual rows or the current page. Approve selected adds them to the approved list. Exclude selected or Return to pending withdraws approval without changing the store. Approval is attached to a WooCommerce ID. Review repurposed products and items that stop syncing separately. All store products of supported types are candidates, including those created outside UltimatePOS.

Preview & edit shows the proposed record. Overrides remain local to the feed. If all descriptions are empty, the feed uses the exact feed title as the description. Missing images or prices still block export. Approved products resume automatically after a blocking issue is resolved. Verify that the brand and image match each item. Use public product images only.

Price and market
Prices use WooCommerce's stored regular price and active sale price in the base currency. They do not calculate quantity breaks, role discounts, tax adjustments or currency conversion. Compare the file to your logged-out retail page before publishing. The initial store and target country come from the WooCommerce base location. The site title is the initial brand and seller. Confirm these values before publishing. Verify country and currency support with Business Hub. Availability in search is not guaranteed.

Publishing
Rebuild and download the gzip file for review. The public URL is off until explicitly enabled in Feed settings. The URL is public without authentication once enabled. Exempt the path /chatgpt-products.jsonl.gz from page caches and CDN caching and ensure the web server routes it to WordPress. Verify the URL in a signed-out session before submitting it to Business Hub. The feed contains one UTF-8 JSON object per line. The plugin does not submit data to OpenAI itself. An external copy may remain until the receiving service refreshes it.

Updates
Reviews and settings rebuild immediately. Product changes invalidate the previous snapshot and request a rebuild via WP-Cron after about 45 seconds. A daily rebuild is also scheduled. WP-Cron requires traffic or a server runner. Stale files return HTTP 503 until rebuilt. Check Build history and blocked items for the last ten builds. Rebuild manually after changing external pricing or URL configuration. The plugin stores its compressed snapshot in WordPress options and builds it in memory. Test larger catalogs on staging.

Translation
The source interface is English. Use languages/arkan-gpt-products.pot to create a locale catalog and compile it to arkan-gpt-products-LOCALE.mo under wp-content/languages/plugins. Store content stays in its original language.

