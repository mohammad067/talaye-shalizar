# First-party analytics

## Scope

The storefront and Laravel panel provide an internal analytics system without
Google Analytics or another third-party tracker. It reports:

- page and product views, popular pages, device type, browser, OS, referrer,
  and traffic channel;
- referrals from search engines, social networks, ChatGPT, Perplexity, Claude,
  Gemini, and Copilot;
- successful and zero-result storefront searches;
- the page view -> product view -> add to cart -> checkout -> order funnel;
- 404 pages, JavaScript errors, failed checkout attempts, and rage clicks.

The report is available only to authenticated Filament administrators at
`/admin/analytics-dashboard`.

## Data flow

1. The browser SDK buffers at most 50 events and sends batches of at most 25.
2. The same-origin Next.js route `/api/analytics` limits the request body and
   forwards it to Laravel with the original user-agent.
3. Laravel validates every event, normalizes paths and search terms, removes
   likely email/phone data, classifies traffic/device data, and writes it once.
4. Event UUID hashes and normalized search identities make retries idempotent.
5. The maintenance queue aggregates daily figures every 10 minutes. The
   scheduler removes expired raw events and summaries daily.

## Privacy and retention

- Raw IP addresses and full referrer URLs are not persisted. Only the referrer
  host is stored.
- Browser visitor and session UUIDs are transformed with HMAC-SHA-256 using
  the Laravel application key before storage.
- Error messages and element labels have email addresses, long numbers, and
  URLs removed. Search terms that resemble email addresses or long phone/order
  numbers are discarded.
- Browser Do Not Track and Global Privacy Control disable collection.
- Default retention is 90 days for raw sessions/events and 730 days for daily
  summaries. Both are configurable through `ANALYTICS_*` environment values.

## Operations

No separate analytics service is required. Run the existing Laravel queue
worker with the `maintenance` queue and run `schedule:run` once per minute.
Useful checks are:

```bash
php artisan schedule:list
php artisan queue:failed
php artisan migrate:status
```

The Next.js process must have the server-only `LARAVEL_API_URL`. Laravel must
have `ANALYTICS_ENABLED=true` and `ANALYTICS_INTERNAL_HOSTS` set to every real
storefront host so internal navigation is classified as direct rather than a
referral.
