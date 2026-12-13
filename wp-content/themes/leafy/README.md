# Leafy

Custom WordPress/WooCommerce child theme (built on Storefront) for **Leafy** — a loose-leaf tea and tea-accessories e-commerce shop.

Built as a solo school CMS project (custom PHP theme, no page builders — Gutenberg only on the blog), covering:

- Custom WooCommerce shop/product/cart/checkout/account styling
- Multilingual (English/Danish) via Polylang
- Performance tuning (reduced transferred page weight — dequeued unused scripts/styles, conditional Stripe loading, image-quality tuning, YouTube facade embeds)
- Accessibility fixes (WCAG A/AA — visible focus states, contrast, semantic alt text, accessible notices)
- SEO (Yoast SEO, clean permalinks, fixed duplicate title tag, hreflang via Polylang)
- Security (Wordfence, remote backups via UpdraftPlus, CSRF-protected custom forms)

## Structure

- `functions.php` — theme setup, custom shortcodes (homepage sections, contact form, video facade, photo grids, Danish shop page), WooCommerce hooks, performance/accessibility/SEO hooks, custom SVG icon set
- `style.css` — all theme styling (design tokens, header/nav, shop/product/cart/checkout/account, responsive layout)

No WooCommerce template files are overridden — everything is done with hooks and CSS, so WooCommerce updates don't break the shop.

## WooCommerce pages

| Page | How it's built |
|---|---|
| Shop / category | Archive banner with category filter pills, product cards with category label and square packshots |
| Product | Two-column grid (gallery with thumbnails + sticky summary), category eyebrow, delivery/payment reassurance list, underline tabs |
| Cart | WooCommerce **Cart block**, restyled (`wc-block-*` selectors) + live "X kr. to free shipping" bar |
| Checkout | WooCommerce **Checkout block**, restyled; Stripe card/Link payment; same free-shipping bar |
| My account | Login/Register cards with a short intro; dashboard navigation card |

The free-shipping bar reads its thresholds from the shipping zones (Free Shipping method minimum amounts) and updates from the blocks cart store (`wc/store/cart`), so it stays correct when quantities or the country change.

## Languages

English is the default; Danish pages (Forside, Butik, Kurv, Kassen, Min konto, Om os, Kontakt, Bæredygtighed, Retur og refusion) are Polylang translations. WooCommerce's cart/checkout/account page lookups are mapped to the current language's translation (`woocommerce_get_{page}_page_id` filters). The shop archive can't be translated with Polylang free, so the Danish "Butik" page renders the same grid with the `[leafy_shop_da]` shortcode. Theme-owned strings use `leafy_t( $en, $da )`; WooCommerce's own strings come from the da_DK language pack. Product names and descriptions are English-only.

## Stack

WordPress + WooCommerce, Storefront parent theme, Polylang, Yoast SEO, WooCommerce Stripe Gateway, Wordfence, UpdraftPlus.
