# Access-log ingestion

Aggregate can ingest automated requests (AI fetchers, AI agents, crawlers, and other
automation) from server or CDN access logs as anonymous rows in `events` with
`tracking_source = 'log'`. Human requests, IP addresses, User-Agents, query strings,
and exact timestamps are discarded in memory and never stored or logged. Paths go
through the same cleaning as tracked ones, so segments that look like identifiers
become `_redacted`, and paths covered by the website's `anonymous_excluded_paths`
are skipped. A batch's record in `processing_tasks` keeps its time to the hour too, so a
batch pushed as a request happens does not show when that was.

Log ingestion is **off by default**. Turn it on in YAML before importing files or
sending batches:

```yaml
feature_flags:
    log_ingestion:
        enabled: true
```

Websites using the `strict` collection profile or with `anonymous_tracking_enabled: false`
always refuse log ingestion.

Raw log rows have their own retention period, `analytics_log_retention_days` (90 days by
default), which applies once `analytics_retention_enabled` is on. Like the other raw
periods it must be at least `analytics_archive_after_days` when archiving is on, and at
most `analytics_archive_retention_days`. See
[archiving and retention](CONFIGURATION.md#archiving-and-retention).

## CLI measurement and file import

The log must record the User-Agent header: use the Combined format, Caddy JSON, or
JSON with `ClientRequestUserAgent`, `user_agent` or `http_user_agent`. A line from a
format without that field, such as the Common format, says nothing about who made the
request, so it is skipped and counted as `skipped_no_user_agent`. A request that sent
no User-Agent (logged as `-` or empty) counts as automation.

When a line names the host it was sent to (`ClientRequestHost`, Caddy's `request.host` or
`host`), the host must be one the website's domain policy allows; others are counted as
`skipped_other_host`. A log without hosts is taken to be the website's own, so split a log
that several websites share before importing it.

Each line also needs a time: the Combined format's own, RFC 3339 with up to nine
decimals, `YYYY-MM-DD HH:MM:SS` in UTC, or Unix seconds, milliseconds, microseconds or
nanoseconds, as text or as a number. A line without one is counted as
`skipped_timestamp`. A time up to five minutes ahead of the server's clock is recorded
in the current hour; one further ahead is counted as `skipped_future`.

Measure a log file first without writing anything:

```bash
php bin/console app:traffic:measure-log /path/to/access.log --top=20
```

Import a finished log file for one website (runs as a `log_import` job and deduplicates
each batch in `processing_tasks` using `log_batch`):

```bash
php bin/console app:traffic:import-log /path/to/access.log --website=<token>
```

Re-running the same file skips batches that were already saved, because a batch is
recognized by its exact lines. Three things make the same requests count twice, so avoid
them:

- importing a file the web server is still writing: wait until the log is rotated;
- importing a file whose lines were edited, sorted or joined with another file since;
- sending the same requests both as a file and to the HTTPS endpoint.

## HTTPS ingestion endpoint

Create a write-only key bound to one registered website (shown once; only its SHA-256 hash is stored
in `config/secrets/log-ingest-keys.yaml`):

```bash
php bin/console app:traffic:log-key:create --website=<token> --name="Cloudflare Logpush" --expires="2027-12-31T00:00:00Z"
php bin/console app:traffic:log-key:list
php bin/console app:traffic:log-key:revoke <id>
```

Creating and revoking a key is recorded in the [audit trail](AUDIT-TRAIL.md) by the key's
name or ID.

Send NDJSON log lines (plain or `Content-Encoding: gzip`) to:

```text
POST https://analytics.example.com/api/logs/receive
Authorization: Bearer <key>
Content-Type: application/x-ndjson
```

With [several servers](CLUSTER.md), send to the administration server
(`https://admin.example.com/api/logs/receive`), not to the collection address. It serves
the endpoint because the keys are in `config/secrets/`, which never leaves it, so a key
works, and stops working, the moment you create or revoke it. The balancer and the
collection servers answer `404`. Import files there too.

`X-Aggregate-Log-Key: <key>` is also accepted. An optional `?website=<token>` query
parameter is checked against the key and rejected with `403` if it does not match.

### Limits and retry behavior

- **Batch size:** up to **5 MiB** compressed and **5 MiB** decompressed per request.
  The sample Nginx (`docs/nginx/aggregate-analytics.conf`) and Apache
  (`docs/apache/aggregate-analytics.conf`) configs raise the body limit for
  `/api/logs/receive` only and disable access logging for that path.
- **Rate:** 120 batches per minute for each key, the same as a reporting API token. Past
  that the answer is `429` with `Retry-After`, and the Worker recipe below sends the
  batch again later. Requests without a valid key are not counted, so limit them at the web
  server or proxy as for any public address.
- **Bad lines and test uploads:** malformed or non-page lines (including Cloudflare
  Logpush's test upload) are skipped and counted, returning `200 OK`.
- **Duplicate batches:** resending an identical batch returns `200 OK` with
  `"duplicate": true` and saves zero new rows.
- **Failures:** only server-side save failures return `500`, so senders such as Logpush
  retry cleanly.
- **Status codes:** `404` when `log_ingestion` is off, `401` for missing/invalid/expired
  keys, `403` for another website's key or an unregistered, strict or disabled website, `400` for invalid
  gzip, `413` above 5 MiB, `415` for unsupported `Content-Encoding`, `429` past 120 batches per minute.

## Cloudflare Logpush setup

1. Choose the **HTTP requests** dataset (`http_requests`) and destination URL:
   `https://analytics.example.com/api/logs/receive?header_Authorization=Bearer%20<key>`
   (URL-encode the key header value).
2. Select at least these fields: `ClientIP`, `ClientRequestHost`, `ClientRequestMethod`,
   `ClientRequestURI`, `ClientRequestUserAgent`, `EdgeResponseStatus`, and
   `EdgeStartTimestamp`.
   Any of Logpush's timestamp formats works.
3. Set the destination max upload size to **5 MB** (the smallest cap Logpush allows).
4. **Filter length limit:** Logpush filters hold about **1,000 bytes**, while listing all
   22 known bot tokens takes about **1,700 bytes**. Filter before sending using shorter
   shared substrings (for example `bot`, `Bot`, `Claude`, `GPT`, `Perplexity`, `Bytespider`,
   `CCBot`, `Diffbot`, `curl`, `python-requests`) or a Cloudflare Worker Transformer.

```json
{
  "where": {
    "and": [
      { "key": "ClientRequestMethod", "operator": "eq", "value": "GET" },
      { "key": "EdgeResponseStatus", "operator": "lt", "value": 300 },
      {
        "or": [
          { "key": "ClientRequestUserAgent", "operator": "contains", "value": "Bot" },
          { "key": "ClientRequestUserAgent", "operator": "contains", "value": "bot" },
          { "key": "ClientRequestUserAgent", "operator": "contains", "value": "Claude" },
          { "key": "ClientRequestUserAgent", "operator": "contains", "value": "GPT" },
          { "key": "ClientRequestUserAgent", "operator": "contains", "value": "Perplexity" },
          { "key": "ClientRequestUserAgent", "operator": "contains", "value": "Bytespider" }
        ]
      }
    ]
  }
}
```

## Cloudflare Worker recipe

If your site already runs on Cloudflare Workers, queue the matching `GET` `2xx` requests
with [Cloudflare Queues](https://developers.cloudflare.com/queues/) after stripping query
strings, and send them in batches. A request per visit would work, but it doubles the
site's traffic to Aggregate for no gain:

```js
const BOT_HINT = /bot|claude|gpt|perplexity|bytespider|diffbot|curl|python-requests/i;

// Call this from fetch() once the response is known.
function queueIfBot(request, response, env, ctx) {
  if (request.method !== 'GET' || response.status < 200 || response.status >= 300) return;
  const ua = request.headers.get('user-agent') || '';
  if (!BOT_HINT.test(ua)) return;
  const url = new URL(request.url);
  ctx.waitUntil(env.LOG_QUEUE.send({
    ClientIP: request.headers.get('cf-connecting-ip') || '',
    ClientRequestHost: url.host,
    ClientRequestMethod: 'GET',
    ClientRequestURI: url.pathname,
    ClientRequestUserAgent: ua,
    EdgeResponseStatus: response.status,
    EdgeStartTimestamp: new Date().toISOString(),
  }).catch(() => {}));
}

export default {
  // async fetch(request, env, ctx) { ... },
  async queue(batch, env) {
    const response = await fetch(env.AGGREGATE_LOG_URL, {
      method: 'POST',
      headers: {
        'Authorization': `Bearer ${env.AGGREGATE_LOG_KEY}`,
        'Content-Type': 'application/x-ndjson',
      },
      body: batch.messages.map((message) => JSON.stringify(message.body)).join('\n'),
    });
    // Queues keeps the batch and tries again later.
    if (!response.ok) throw new Error(`Aggregate answered ${response.status}`);
  },
};
```

```toml
# wrangler.toml
[[queues.producers]]
queue = "aggregate-logs"
binding = "LOG_QUEUE"

[[queues.consumers]]
queue = "aggregate-logs"
max_batch_size = 100
max_batch_timeout = 60
```

Store `AGGREGATE_LOG_KEY` as a Worker secret (`wrangler secret put AGGREGATE_LOG_KEY`). The
queue holds addresses and User-Agents in your Cloudflare account until a batch is sent.
