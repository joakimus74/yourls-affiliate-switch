# Security

The plugin does not call a store or an affiliate network. Rewritten targets stay `http` or `https`. The disclosure page is served through `yourls-loader.php` so a front page in redirect mode cannot send it away. The only cookie is `aff_seen`, and only in first-visit mode: first-party, `HttpOnly`, `SameSite=Lax`, 180 days.

## Reporting

Describe a problem privately to the maintainer of the install. Do not open a public issue that includes a working exploit, a live token, or a recovery code.
