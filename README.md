# PressWOW Redirect

Modular redirect management for manual redirects, automatic permalink-change redirects, 404 logging, trailing-segment repairs, attachment redirects, canonical domain enforcement, and toggling WordPress core's `/random/` redirect on WordPress 7.2+ and PHP 8.5+.

## Purpose

- Manages exact and `*` wildcard redirects (`pwredir_redirect`) with `.htaccess` synchronization, PHP fallback matching, conflict review, and REST target search.
- Logs non-probing 404s without IP addresses, repairs single-segment trailing 404s and thin attachment pages, enforces Site Address origins, and exposes WordPress Abilities.
- Receives authenticated updates from PressWOW Console via `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE`.

Licensed under the [MIT License](LICENSE.md).
