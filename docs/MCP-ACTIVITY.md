# MCP activity

Websites are increasingly read through AI apps. A site can offer its content and
actions to them through a [Model Context Protocol](https://modelcontextprotocol.io/)
(MCP) server, and then a person may get an answer without ever opening a page. Aggregate
can count what AI apps ask of such a server, beside the page views of the same website,
as anonymous rows in `events` with `tracking_source = 'mcp'`.

Any website's MCP server can [send its activity](#send-activity), and Aggregate can
[count its own](#count-aggregates-own-mcp-server). To let an AI assistant read your
analytics, see [MCP server for AI assistants](MCP.md).

## What it counts

One request makes one row.

| Event name | Path | When |
| --- | --- | --- |
| `mcp_content_read` | The page's own path, such as `/pricing`, or `/mcp/resources/<name>` for content without a page | Content was returned |
| `mcp_tool_call` | `/mcp/tools/<name>` | Any other tool call |
| `mcp_skill_load` | `/mcp/skills/<name>` | The main file of a skill your server offers was read |
| `mcp_discovery` | `/mcp/discovery` | A handshake, or a listing of tools, resources or skills |

What it cannot tell you:

- **How many connections or people there were.** The current MCP version has no
  sessions, and earlier ones let an app connect again at any time. Count requests.
- **Every skill used.** A skill installed in an AI app runs there and never reaches your
  site. A skill load says the app fetched the skill, not that it followed it, and apps
  may keep a copy, so repeat use can go unseen.
- **Discovery is not use.** Apps list what a server offers whether or not anyone asks
  for it. Leave `mcp_discovery` out of usage figures.

Never add MCP rows to page views. One question to an AI app can cause several reads, and
a read is not a visit. Compare the two for the same path instead.

## Turn it on

MCP activity is **off by default**. Turn it on in Feature flags or in YAML:

```yaml
feature_flags:
    mcp_activity:
        enabled: true
```

Create a write-only key for each server that will send. It is shown once; only its
SHA-256 hash is stored, in `config/secrets/mcp-activity-keys.yaml`:

```bash
php bin/console app:mcp-activity:key:create --website=<token> --name="Docs MCP server"
php bin/console app:mcp-activity:key:list
php bin/console app:mcp-activity:key:revoke <id>
```

The list shows the hour each key last sent something. Check it when the numbers stop: a
server that no longer sends looks the same as one nobody asks. Creating and revoking a
key is recorded in the [audit trail](AUDIT-TRAIL.md) by its name or ID. A key can only add
activity to its one website, and an access-log key does not work here.

Websites using the `strict` collection profile, or with `anonymous_tracking_enabled: false`,
refuse MCP activity, as they refuse [access logs](LOG-INGESTION.md).

## Send activity

```text
POST https://analytics.example.com/api/mcp/receive
Authorization: Bearer <key>
X-Aggregate-Batch-Id: <a new random ID for each batch>
Content-Type: application/x-ndjson
```

The body holds one JSON object per line:

```json
{"kind":"content_read","page":"/pricing","app":"claude","outcome":"ok"}
{"kind":"tool_call","name":"search_listings","app":"chatgpt","outcome":"error"}
{"kind":"skill_load","name":"billing/refunds","outcome":"ok"}
{"kind":"discovery","app":"claude-code","outcome":"ok"}
```

| Field | Value |
| --- | --- |
| `kind` | `content_read`, `tool_call`, `skill_load` or `discovery` |
| `page` | For `content_read`: the path of the page that holds the same content, starting with `/` |
| `name` | Otherwise: the tool's, skill's or resource's fixed name. Up to 128 letters, digits, `_`, `-`, `.` and `/`. `discovery` has none |
| `app` | Optional: the name the app states about itself (`clientInfo.name`) |
| `outcome` | `ok` or `error` |

Three rules for the sender:

- **Never send a tool's inputs or results.** People type names, health details and account
  numbers into AI apps. A line with any field other than the five above is refused whole.
- **Send only names your server defined.** An AI app can call a tool that does not exist,
  with a person's words in its name. Aggregate cannot tell; your server can.
- **Answer the AI app first.** Send afterwards, with a short timeout, and drop the batch
  if it fails. Repeat the same batch ID if you do send it again.

The app is matched to a short list (`claude`, `claude_code`, `chatgpt`, `copilot`, `cursor`,
`gemini`, `mistral`, `perplexity`, `vs_code`, `windsurf`), or becomes `other` or `not_stated`.
The stated name itself is not kept. Nothing verifies it, so read it as a claim. Under the
2025 versions of MCP an app gives its name only in the handshake, so expect many
`not_stated` rows from a server that keeps no sessions.

### PHP

```php
<?php

/** @param list<array<string, string>> $activity */
function sendMcpActivity(array $activity): void
{
    if ($activity === []) {
        return;
    }
    // Under PHP-FPM this ends the answer to the AI app before anything is sent.
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    $request = curl_init((string) getenv('AGGREGATE_MCP_URL'));
    curl_setopt_array($request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => implode("\n", array_map('json_encode', $activity)),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer '.getenv('AGGREGATE_MCP_KEY'),
            'X-Aggregate-Batch-Id: '.bin2hex(random_bytes(16)),
            'Content-Type: application/x-ndjson',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 2,
    ]);
    curl_exec($request);
}

// After echoing the answer to the AI app:
sendMcpActivity([
    ['kind' => 'content_read', 'page' => '/pricing', 'outcome' => 'ok'],
]);
```

### Node.js

```js
import { randomUUID } from 'node:crypto';

const waiting = [];

// Call it after answering, with a name your server defined.
export function recordMcpActivity(activity) {
  if (waiting.length < 1000) waiting.push(activity);
}

export async function sendMcpActivity() {
  const lines = waiting.splice(0, 200);
  if (lines.length === 0) return;
  await fetch(process.env.AGGREGATE_MCP_URL, {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${process.env.AGGREGATE_MCP_KEY}`,
      'X-Aggregate-Batch-Id': randomUUID(),
      'Content-Type': 'application/x-ndjson',
    },
    body: lines.map((line) => JSON.stringify(line)).join('\n'),
    signal: AbortSignal.timeout(2000),
  }).catch(() => {});
}

setInterval(sendMcpActivity, 10_000).unref();

// recordMcpActivity({ kind: 'tool_call', name: 'search_listings', app: 'claude', outcome: 'ok' });
```

### Python

```python
import json
import os
import queue
import threading
import time
import urllib.request
import uuid

waiting = queue.Queue(maxsize=1000)


def record_mcp_activity(**activity):
    """Call it after answering, with a name your server defined."""
    try:
        waiting.put_nowait(activity)
    except queue.Full:
        pass


def send_mcp_activity():
    lines = []
    while len(lines) < 200:
        try:
            lines.append(json.dumps(waiting.get_nowait()))
        except queue.Empty:
            break
    if not lines:
        return
    request = urllib.request.Request(
        os.environ["AGGREGATE_MCP_URL"],
        data="\n".join(lines).encode(),
        headers={
            "Authorization": "Bearer " + os.environ["AGGREGATE_MCP_KEY"],
            "X-Aggregate-Batch-Id": uuid.uuid4().hex,
            "Content-Type": "application/x-ndjson",
        },
    )
    try:
        urllib.request.urlopen(request, timeout=2).close()
    except OSError:
        pass


def _send_regularly():
    while True:
        time.sleep(10)
        send_mcp_activity()


threading.Thread(target=_send_regularly, daemon=True).start()

# record_mcp_activity(kind="skill_load", name="billing/refunds", outcome="ok")
```

A server that stops loses what it had not sent yet, up to ten seconds of activity in the
Node.js and Python examples.

## Count Aggregate's own MCP server

Aggregate's [MCP server for AI assistants](MCP.md) can count the requests it answers. It
is the quickest way to see MCP activity in your reports, but it measures people asking
about your analytics, not use of your website. So give it a website entry of its own:

1. Add a website on the Websites page, or with `app:create-website`, for example named
   "Analytics assistants".
2. Turn on the `mcp_activity` feature flag.
3. Choose that website under **Reporting → API tokens → Settings**, in YAML, or on the
   command line. No key is needed.

```bash
php bin/console app:config set reporting-api.mcp_own_activity_website <token>
```

```yaml
mcp_own_activity_website: '<token>'   # empty: not counted, the default
```

A tool call is stored as `/mcp/tools/query_view`, a read of the guide or of a view's
description as `/mcp/resources/guide` or `/mcp/resources/views/<view>`, and a handshake or
listing as discovery. The tool's arguments, including which view was asked for, are not
stored here. The [audit trail](MCP.md#usage-log) records each tool call with its view, and
the two should agree: every tool call in the audit trail is one `mcp_tool_call`.

The app is known when an assistant [signed in](MCP.md#sign-in), and from the handshake. An
API token does not say which app uses it, so its calls are `not_stated`. An assistant is
answered even when its request cannot be counted.

## Limits and answers

- **Batch size:** up to 64 KiB, uncompressed.
- **Rate:** 600 batches per minute for each key.
- **Several servers:** in a [cluster](CLUSTER.md), send to the administration server
  (`https://admin.example.com/api/mcp/receive`). The keys are in `config/secrets/`, which
  never leaves it. The other servers answer `404`.

| Status | Meaning |
| --- | --- |
| `200` | Received. `stored` is the number of new rows; `duplicate` is true when this batch ID was already stored. `skipped_malformed`, `skipped_unknown_field` and `skipped_excluded` count the lines that were not |
| `400` | The batch ID is missing or not 16 to 64 letters, digits, `-` or `_`, or the body is empty |
| `401` | The key is missing, wrong, revoked or expired |
| `403` | The website is unregistered, strict, or has collection turned off |
| `404` | `mcp_activity` is off, or this server does not receive activity |
| `413` | More than 64 KiB |
| `415` | The body is compressed |
| `429` | Too many batches; wait for `Retry-After` seconds |
| `500` | The batch could not be saved |

## What is stored

| Kept | Never kept |
| --- | --- |
| The kind of activity | Tool inputs, results and prompts |
| The tool, skill, resource or page path | People, accounts, sessions and keys |
| The AI app, from the short list | The stated app name, its version, IP addresses and User-Agents |
| Whether it worked | Error messages |
| The UTC hour it was received | The exact time |

Aggregate sets the hour and the source itself. Paths go through the same cleaning as
tracked ones, so segments that look like identifiers become `_redacted`, and paths covered
by the website's `anonymous_excluded_paths` are skipped. Rows are always anonymous: there is
no browser, so no consent choice applies or is looked up. The referrer channel and viewport
are `unknown` and the device class is `bot`. Each batch is one `processing_tasks` row with
its hour, its number of rows and a keyed hash of its ID.

Raw MCP rows follow `analytics_anonymous_retention_days` and are archived like tracked
rows. Whether and how to mention this in your privacy notice is your decision.

## Read it

MCP rows are in the hourly, daily and roll-up [reporting views](BI-CONNECTION.md), with small
counts withheld as for any other source. Filter `tracking_source = 'mcp'`, and prefer
`bi_anonymous_daily_rollup_v1` while there are only a few requests a day. A connected
[assistant](MCP.md) can answer "how much was our MCP server used last week, by tool?".

The app and the outcome are the event properties `mcp_app` and `mcp_outcome`. They appear
only in the private `analytics_custom_*` views, once your [data model](DATA-MODEL.md) gives
them a column, and archiving drops them:

```yaml
custom_data_properties:
  # ...your other properties...
  mcp_app: { type: string, column: mcp_app }
  mcp_outcome: { type: string, column: mcp_outcome }
```

For readable names in BI tools, add labels for the `mcp_*` event names to the
[BI glossary](BI-GLOSSARY.md).
