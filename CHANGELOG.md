# Changelog — qoliber/trident-php

The per-version notes live in README.md (one section per release); this file
lists them in order.

## 1.9.2 — unreleased
- Fix: the admin transport no longer passes `CURLOPT_NOPROXY` in Guzzle's
  `curl` request option. Guzzle 7.11 and later report that as deprecated on
  every admin request (frameworks log the notice), and Guzzle 8 rejects it.
  Environment proxies stay off for admin traffic, now through Guzzle's
  `proxy` option set to the empty string, which reaches libcurl as
  `CURLOPT_PROXY ""`: no proxy, not even one from the environment. A test
  runs the real Guzzle and libcurl stack with every proxy variable pointing
  at a listener, and checks that nothing reaches it and no deprecation is
  raised (Guzzle 7.5.0 and 7.15.5).
- `TridentFactory`'s default client no longer requires libcurl's
  `CURLOPT_NOPROXY` constant.

## 1.9.1 — 2026-12-09
- Fix: `TridentClient::ban()` (and `TridentManager::ban()`) purges the URLs
  its regular expression matches, through the engine's `/admin/purge/pattern`.
  It posted `{"pattern"}` to `/admin/purge/url`, which takes a `url`, so the
  engine answered 400 every time. `createBan()` is unchanged and remains the
  call that also records the ban in the engine's ban list.

## 1.9.0 — 2026-12-04
- `Compatibility::TRIDENT` is `'1.9'`: this library targets Trident 1.9, in
  lockstep with the engine's minor release. Connected to a 1.8 engine, the
  shared dashboard's compatibility row says to upgrade Trident. The
  integrations released with it require `~1.9.0`.
- **Behaviour change:** `CacheControlMiddleware` answers a request that carries
  a `Cookie` or `Authorization` header with `private`, unless the handler
  calls the new `setPublic()`. `setTtl()` alone does not make such a response
  public. Before, every response without its own `Cache-Control` went out
  `public, max-age=3600`, whoever asked.
- Fix: `disableCache()`, `setTtl()` and `setPrivate()` take effect when called
  from a request handler. They used to return a new request that the
  middleware never saw, so they did nothing. If your handlers call them, check
  that the pages they mark are the ones you mean.
- New: `CacheControlMiddleware::setPublic()` marks a response as shareable
  although the request carried credentials. Use it only for a response that is
  the same for every visitor.
- Fix: a DNS lookup killed at its deadline is reaped before the call returns,
  even on a loaded host. The resolver waited for the killed lookup process
  only until the deadline: at most 45 ms after SIGKILL, and about 15 ms for a
  200 ms deadline. A host too loaded to retire the process in that time left
  it as a zombie of the calling PHP worker. A killed lookup now gets at least
  250 ms to exit, even past the deadline. If it has still not exited, the call
  fails as before, with `Native DNS worker could not be retired within the
  request deadline`.
- (The four entries above were filed under "1.8.2 — unreleased" until 1.9.1;
  they came after the v1.8.2 tag and shipped in 1.9.0.)

## 1.8.2 — 2026-11-08
- Fix: native DNS validation shares finite request/connect deadlines, with the
  remaining cURL budgets debited after resolution. Preserve native A/NSS/AAAA
  lookup, all-address metadata refusal and checked-address pinning.
- Deployment: bounded hostname requests require a matching trusted PHP CLI,
  enabled process functions and qualified nonblocking pipes. Missing capability
  fails explicitly; no unbounded fallback is used. Numeric hosts, explicit zero
  options and caller-configured PSR-18 clients retain their existing behavior.
  See the README's guarded transport deadline requirements and upgrade guide.
- Fix: Launch start preserves explicit owned URLs and `auto_complete: false`
  through the shared admin service, manager and HTTP client. The shared admin
  service refuses missing, malformed and foreign URLs before engine transport.
- The integrations of Trident 1.8.2 require `~1.8.2`.

## 1.8.1
- New: `Compatibility` — the Trident release line this library targets
  (`Compatibility::TRIDENT = '1.8'`) and `Compatibility::warning()`, which the shared
  `Admin\AdminService` dashboard now shows as a "compatibility" row when a connected
  engine runs another MAJOR.MINOR. Packages are versioned in lockstep with the engine
  (MAJOR.MINOR = Trident's, PATCH per package).

## 1.8.0
- New: `Delivery\OutboxDelivery`, `Config\Settings`, `Config\SettingsResolver`,
  `Tags\TagPolicy` (moved from qoliber/trident-symfony so every platform shares them).
- Fix: `TagPolicy::purgeTags()` ignores blank tags (they became the bare prefix).
- New: `Delivery\NotBeforeStore` — rows that must not be delivered before a moment (a
  scheduled price's start/end); `Drainer::drainAll()` ("deliver now") holds them back and
  still delivers every early-deliverable row. `InMemoryOutboxStore` implements it.

## 1.7.0
- `Http\NetworkGuard`, `Http\TransportFactory`, `Security\TokenVault`,
  `Delivery\ApiHostAllowlist`, the shared `Admin\AdminService`, `Drainer::drainAll()`.

## 1.6.0, 1.5.0, 1.4.x
- See README.md.
