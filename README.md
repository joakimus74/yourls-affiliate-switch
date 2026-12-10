# Affiliate Switch for YOURLS

[![Listed in Awesome YOURLS!](https://img.shields.io/badge/Awesome-YOURLS-C5A3BE)](https://github.com/YOURLS/awesome-yourls/)

An opt-in companion to [AI Connector](https://github.com/joakimus74/yourls-ai-connector). A short link stays a normal redirect until you turn affiliate tagging on for that keyword. When it is on, the plugin adds your tag for the matching store, removes other affiliate tags and common tracking parameters, and can show an advertising disclosure before the visitor continues.

The public theme is neutral. Another plugin may add a theme with the `aff_themes` filter. This package does not include a personal or city brand.

License: MIT.

## Install

Clone this repository into `user/plugins/yourls-affiliate-switch` and activate **Affiliate Switch**. Open **Affiliate links** in the admin menu.

No request is made to a store or an affiliate network when a link is built or when the disclosure page is shown.

## What it does

Built-in marketplaces are Amazon Sweden (`amazon-se`), Amazon United States (`amazon-com`), and Amazon Germany (`amazon-de`). Each one has its own tag. The tag is the `tag` query parameter. A saved tag replaces any tag already on the address. Known tracking parameters, including `linkCode`, `pd_rd_*`, and `ref_`, are removed. The product path is kept. `http` is rewritten to `https`.

Add another marketplace in the admin, or from the API, with either a query parameter or an `https` template that contains `{url}` and `{tag}`. A plugin can also add marketplaces with the `aff_marketplaces` filter and language routing with `aff_locale_map`.

Locale switching is off by default. When you turn it on, an Amazon product (an address with `/dp/` or `/gp/product/` and a 10-character id) can be sent to `amazon.se`, `amazon.com`, or `amazon.de` from the visitor’s `Accept-Language`, and only if that store has a tag. A search address is not moved. The visitor can also pick a store on the disclosure screen. There is no geo IP database and no paid API. A product that is not sold in the other store can still 404 there; leave locale switching off if you do not want that.

Affiliate tagging is off for every keyword until you turn it on. The admin page lists the keywords that are on.

## Disclosure

Three modes:

- **Never** (default). The visitor is redirected immediately. The disclosure page remains public.
- **Always**. Every visit shows a page first. Continuing opens the store. Stopping opens the disclosure page. Nothing is stored.
- **First visit**. The page is shown until the visitor continues. Continuing sets one first-party cookie, `aff_seen`, for 180 days, `HttpOnly` and `SameSite=Lax`. It is used only to remember that the disclosure was passed. No other mode sets a cookie.

Automatic continuation is off. You can set 5 to 30 seconds. The timer is a normal script, not a meta refresh, and the page has a Pause button. The timer does not start when the visitor prefers reduced motion. With JavaScript off, the visitor uses the button.

The public page is `YOURLS_SITE/yourls-loader.php?aff_page=disclosure`. A preview of the screen is `YOURLS_SITE/yourls-loader.php?aff_page=preview`. Add `lang=sv` or `lang=en`. The loader address is required when the site root redirects. The texts are editable in both languages. The default Swedish heading is **Reklam**.

The neutral theme uses black text on white and white text on a dark blue button. Both pairs are above 7:1. A theme that falls below 7:1 is not offered. You can paste an SVG logo. Scripts in that file are removed.

## With AI Connector

`get_affiliate_settings`, `list_affiliate_markets`, and `list_affiliate_links` are read-only. `set_affiliate_settings`, `set_affiliate_market`, and `set_link_affiliate` change data and are marked for approval. They are not marked destructive. `discover_capabilities` lists the same actions.

## Privacy

The plugin does not call a third party, does not embed a third-party script, and does not sell data. The disclosure page says so. The only cookie is the one described above, and only in first-visit mode.

## Terms, not legal advice

You have to follow the programme you join. For Amazon Associates that includes a clear disclosure that you may earn from qualifying purchases, and the programme’s own rules about links. Swedish marketing rules (marknadsföringslagen, and guidance from Konsumentverket) expect commercial content to be identifiable as such; the default Swedish screen starts with **Reklam**. Required sentences change. Edit the texts to match the wording you are required to use. This plugin does not register you, does not check that your tag is valid, and is not legal advice.

Requires YOURLS 1.10.5 or newer and PHP 8.1 or newer. To upgrade, replace this folder. Settings stay in the database. Deactivating does not delete them. 


## Upgrade and uninstall

Replace this directory, or pull the latest commit, to upgrade. When this plugin needs a library, `vendor/` is already included. Settings stay in the YOURLS database. Deactivating or deleting the plugin does not delete those settings. If password sign-in was turned off, put `define('YOURLS_PASSKEY_PASSWORD_LOGIN', true);` in `user/config.php` before removing [Passkeys](https://github.com/joakimus74/yourls-passkeys), or deactivate that plugin and the password form returns.

## Security

The plugin does not call a store or an affiliate network. Rewritten targets stay `http` or `https`. The disclosure page is served through `yourls-loader.php` so a front page in redirect mode cannot send it away. The only cookie is `aff_seen`, and only in first-visit mode: first-party, `HttpOnly`, `SameSite=Lax`, 180 days.

Report a vulnerability privately to the maintainer of the install. Do not open a public issue that includes a working exploit, a live token, or a recovery code. See [SECURITY.md](SECURITY.md).

## Accessibility

Pages this plugin renders aim at WCAG 2.2 AAA for contrast, target size, and keyboard use, and at least AA elsewhere. Text, buttons, and links it colours are at least 7:1. Focus is a 3px outline. Action controls are at least 44px on the short side. Errors are exposed as alerts. This is not a certificate for unmodified YOURLS admin screens.

## Other plugins

- [AI Connector](https://github.com/joakimus74/yourls-ai-connector)
- [QR Styles](https://github.com/joakimus74/yourls-qr-styles)
- [Front Page & Themes](https://github.com/joakimus74/yourls-front-themes)
- [Passkeys](https://github.com/joakimus74/yourls-passkeys)
- [External sign-in](https://github.com/joakimus74/yourls-oidc-login)
- [Link check](https://github.com/joakimus74/yourls-link-checker)
- [Hide Version](https://github.com/joakimus74/yourls-hide-version)

## Svenska

Affiliate Switch är ett YOURLS-tillägg. En kort länk är en vanlig omdirigering tills du slår på annonstagg för just det nyckelordet. Då läggs din tagg till för rätt butik, andras taggar och vanlig spårning tas bort, och besökaren kan få en reklamsida innan butiken öppnas.

Inbyggda butiker är Amazon Sverige, Amazon USA och Amazon Tyskland. Fler butiker kan läggas till i admin eller via API, antingen som en parameter i adressen eller som en https-mall med `{url}` och `{tag}`.

Språkbyte är av som standard. När det är på kan en Amazon-produkt flyttas till amazon.se, amazon.com eller amazon.de utifrån `Accept-Language`, men bara om den butiken har en tagg. En sökadress flyttas inte. Besökaren kan också välja butik på reklamsidan. Ingen betald geo-tjänst används.

**Aldrig** är standard: besökaren går direkt vidare och informationssidan finns kvar. **Varje besök** visar sidan varje gång, utan kaka. **Första besöket** sätter en förstapartskaka, `aff_seen`, i 180 dagar, och bara då. Automatisk vidaregång är av. Sätts den till 5–30 sekunder går den att pausa, och den startar inte om besökaren vill ha mindre rörelse.

Informationssidan är `YOURLS_SITE/yourls-loader.php?aff_page=disclosure`. Förhandsvisning är `YOURLS_SITE/yourls-loader.php?aff_page=preview`. Lägg till `lang=sv` eller `lang=en`. Adressen går via `yourls-loader.php` så att en startsida i omdirigeringsläge inte skickar bort den. Standardrubriken på svenska är **Reklam**. Texterna kan ändras. Temat Neutral har textkontrast över 7:1.

Tillägget anropar ingen butik och ingen annonsör. Det är inte juridisk rådgivning. Du ansvarar för affiliateprogrammets villkor och för att märka kommersiellt innehåll enligt marknadsföringslagen och Konsumentverkets vägledning. Redigera texterna så att de följer den formulering du måste använda.

## How AI was used

This plugin was built with heavy AI assistance, using Cursor cloud agents between November and December 2026. The exact model version for each change was not recorded. I (Joakim Uppsäll-Sjögren) decided what it should do, wrote the requirements, including the accessibility goals, and tested it on my own live YOURLS install. Most of the code, tests and documentation were written by the AI agents, which is why the commits are by `Cursor Agent`. Every change was checked against the automated tests before it was published.

If you find a bug or a security issue, please open an issue.
