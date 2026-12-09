# MockDeck user guide

This guide covers every currently implemented MockDeck feature and the normal operator workflow. It describes the application as shipped; planned features are listed separately under [Current limitations](#current-limitations).

MockDeck's application code is source-available under the [PolyForm Strict License 1.0.0](../LICENSE). Review [licensing and third-party notices](LICENSING.md) before use; commercial use, modification and redistribution require separate permission unless independently authorized. Previously released MIT versions and third-party packages/fonts retain their existing licenses.

## 1. Start and sign in

Follow the [first-time setup guide](SETUP.md) from the repository root in Bash/WSL. Docker Compose v2, Make, Python 3 and curl are required; PHP, Composer and PostgreSQL run in containers.

```bash
make setup
# Read the generated dashboard credentials in .env.
make up
make health
```

For a new `.env` without a complete certificate pair, setup selects certificate-free HTTP and generates no certificates. Existing `.env` values and protocol selection are preserved; run `make http-enable` if needed before `make up` to select HTTP only. Read credentials from `.env`; do not replace it during updates. Migrations run automatically. For HTTP + HTTPS on the same port, install mkcert, then run `make https-setup`, `make up`, `make health`, and `make https-check`. Follow [Local HTTP and HTTPS](HTTPS.md) for Windows/WSL certificate trust. `make help` shows effective Compose files, APP_URL scheme and the next command without secrets.

Open `http://localhost:18473/dashboard` (or `https://localhost:18473/dashboard` when enabled). The dashboard uses the username and password configured by:

```dotenv
MOCK_DASHBOARD_AUTH_ENABLED=true
MOCK_DASHBOARD_USERNAME=admin
MOCK_DASHBOARD_PASSWORD=a-unique-dashboard-password
```

Login attempts are rate-limited. Use the user menu to sign out. Setting `MOCK_DASHBOARD_AUTH_ENABLED=false` is intended only for a trusted local environment.

> **Security note:** The dashboard password is a pre-shared plaintext env string, not a bcrypt or argon2 hash. The comparison uses `hash_equals()` to prevent timing-based enumeration. Because the password lives in `.env`, its security depends entirely on protecting that file. Use a strong, unique `MOCK_DASHBOARD_PASSWORD` value and ensure `.env` is not readable by other system users or committed to version control.

## 2. Dashboard navigation and preferences

The workbench uses a persistent top bar, a left navigation rail and a contextual sidebar. The rail opens Endpoints, Logs, Import / export, Environments and Documentation. Use **Toggle workspace sidebar** to recover editing space; its desktop collapsed state is remembered. At narrower widths it opens a temporary sidebar; Escape closes it and returns focus to the toggle. Mobile uses the labelled Menu for global destinations.

When creating or editing an endpoint, the sidebar offers a separate search and flat Collection filter with 15 endpoints per page. It never lists run-owned mocks or shows request credentials. The main registry retains its own filters, pagination and bulk actions. Endpoint editing uses Editor, Callback and Settings. Editor keeps Request/Matching controls on the left and Responses on the right; narrower layouts stack these panes.

Open shortcut help with **?** or **Shortcuts** in the footer and uncheck **Enable N, / and ? shortcuts outside text fields** to disable single-character shortcuts. This preference persists; Ctrl/⌘+Enter remains available. Theme, log density, sidebar visibility and shortcut preference are presentation settings; endpoint values and secrets are not stored by the new workbench preference script.

The dashboard contains:

- **Endpoints** — create, find, manage, duplicate, enable, disable, export, and delete mock endpoints.
- **Request log** — inspect matched, fallback, and unmatched requests.
- **Import / export** — move native MockDeck configuration between installations.
- **Documentation** — the in-app operator reference.

The theme control offers **System**, **Light**, and **Dark**. Light and Dark are stored in the browser; System removes the override and follows the operating system. Theme selection and request-log density persist across Livewire navigation and reloads without a wrong-theme flash. The browser favicon follows the system colour preference, while the in-app brand badge follows the effective dashboard theme.

Keyboard shortcuts are ignored while typing in a form control:

| Shortcut | Action |
|---|---|
| `N` | Open New endpoint |
| `/` | Focus the current endpoint or request-log search |
| `?` | Open shortcut help |
| `Ctrl+Enter` / `⌘+Enter` | Save the endpoint form |

## 3. Create an endpoint from cURL

1. Select **New endpoint**.
2. Replace the example with one complete absolute HTTP or HTTPS cURL command.
3. Review the parsed method, URL, query, headers, cookies, and body. MockDeck parses text and never executes the pasted command.
4. Click the page title to set an optional name; Enter or blur accepts, Escape cancels, and clearing it restores the derived method/path. Set enabled state and integer priority in **Settings**.
5. Open **Matching** and choose a matching policy:
   - include meaningful headers;
   - ignore `Cookie`;
   - ignore configured authentication headers;
   - ignore both cookies and authentication; or
   - ignore all headers.
6. Review the canonical request, signature variant, and SHA-256 hash.
7. Save the endpoint and configure at least one response.

An endpoint with zero saved responses shows a **No response** badge and an **Add response** link in the registry. The link opens the Responses pane in Editor, where the persistent note explains the diagnostic 500 until a response is saved. The note and pane cue clear immediately after saving a response, including for imported Postman requests with no saved examples. No placeholder response is created.

Editor, Callback and Settings are the primary tasks. In Editor, Request and Matching are subtabs in the left pane, with the full Signature preview below them; the right pane contains Responses. At desktop widths above 1100px each pane scrolls independently; at narrower widths they stack in one scrolling workspace. Callback and Settings each use the full workspace. The top tabs and global save bar remain outside pane scrolling and clear the shell statusbar. Switching keeps unsaved edits in the same mounted components. Existing ?tab=request, matching and response links open their corresponding Editor area; ?tab=callback stays Callback; ?tab=settings opens Settings and ?tab=editor opens Editor. **Save changes** saves request settings and response/selection/callback drafts, including drafts held for another response. **Cancel edit** discards the selected response draft; navigating away asks before discarding unsaved work. The header's **History** button opens endpoint versions from every tab.

In-app navigation away from a dirty editor opens the shared **Discard unsaved changes?** confirmation. Reload and tab close use the browser's own leave prompt; its wording is browser-controlled and the browser may not show it. Unsaved edits are held in memory only: there is no autosave or draft recovery. Accepting a leave prompt discards unsaved edits; saved changes remain.

After session expiry, the next page load or Livewire action redirects to the login page in the observed runtime checks; no 419 was observed. The browser leave prompt may appear during that navigation. Accepting it loses unsaved edits, while saved changes remain. Cancelling a prompt can retain the old page temporarily; it is not draft recovery.

Authentication is ignored by default for newly created endpoints. Transport metadata such as `Host`, `Content-Length`, `User-Agent`, `Accept`, `Connection`, and `X-Request-ID` is always excluded because clients and proxies can change it.

Absolute URLs are required during configuration, but scheme, host, and port are not part of the signature. An endpoint created from `https://api.example.test/v1/items` is invoked through the MockDeck host at `/v1/items`.

URL-embedded credentials, relative URLs, non-HTTP schemes, file-backed cURL bodies, and unsupported unsafe input are rejected.


Use **Response to edit** to select a saved response, or **New response** to restore/start the new-response draft. Each response keeps its own draft. **Cancel edit** still discards only the current draft. The editable form appears before the full response-selection/configured-pool list; Weighted, Sequence, Rule-based, rule conditions, reordering, History and Delete remain available below it. No response is created by choosing a row or starting a draft.

**Settings** contains enabled state, priority, collection, tag assignment/creation and every Environment availability override. These remain part of the existing endpoint Save changes operation. The inline title retains its independent Enter/blur rename behavior. Validation of these metadata fields opens Settings; request and matching errors open the appropriate Editor subtab.

For a saved endpoint, **Copy mock curl** and **Logs** stay beside the primary tabs. Copy uses the saved request and active Environment at click time, excludes unsaved request changes, and shares the registry's existing clipboard/error handling. The source URL and canonical draft are labelled separately. A valid copied invocation is not proof that a response exists; until one is saved, the diagnostic 500 remains.

## 4. Understand request matching

The canonical request contains the uppercase method, normalized path/query, selected lowercase headers, one blank line, and the canonical body. JSON object keys are sorted recursively; JSON array order is retained. Repeated query values keep their order.

For endpoints created in the editor, **Ignore cookies** starts off, including when the saved cURL has no `Cookie` header. An incoming request carrying `Cookie` will not match a saved request without it unless cookies are excluded by the matching policy.

| Variant | Included data | Specificity |
|---|---|---:|
| V1 | Method, path/query, meaningful headers, body | 50 |
| V2 | V1 without `Cookie` | 40 |
| V3 | V1 without configured authentication headers | 40 |
| V4 | V1 without cookies or authentication headers | 30 |
| V5 | Method, path/query, body only | 10 |
| V6 | Configured field exclusions and/or path pattern; retained request parts remain exact | underlying header policy |

When more than one enabled endpoint matches, MockDeck chooses:

1. highest priority;
2. literal path before a parameterized path;
3. highest header-policy specificity;
4. lowest endpoint database ID as the stable tie-breaker.

Exact duplicate signatures are blocked. A broad header-free endpoint and a narrower header-aware endpoint can coexist; use priority to make an intentional override explicit.

Request-log match labels mean:

- **hash** — an incoming candidate hash matched the stored endpoint;
- **fallback** — canonical text matched after a stored hash drifted;
- **none** — no enabled endpoint matched.

## 5. Manage the endpoint registry

The endpoint workspace has a search field followed by labelled Method, State, Sort and Collection filters and the Tags menu. Search name, method, path, or raw cURL; sort by recent update, name, or priority. The result count above the rows shows the filtered total relative to all ordinary endpoints. Each page contains up to 15 endpoints. Clear filters restores the full registry and the default sort.

Each endpoint row supports:

- open/edit by selecting the row;
- enable or disable without deleting configuration;
- copy a mock-host cURL command;
- duplicate as a disabled endpoint;
- delete the endpoint and all of its responses.

Use **Select page** or individual row checkboxes to expose the bulk action strip. The page checkbox shows a mixed state when only some visible rows are selected. Selection is retained across pages and filters; the strip states both the total selected and how many are on this page. **Clear selection** clears the whole selection, including hidden pages. Bulk **Enable**, **Disable**, **Move to collection**, **Add tags** and **Delete** clear selection after success; **Export** keeps it. Export uses the existing redacted native 1.5 format. Bulk delete requires the shared confirmation dialog. Review the full selected count before applying an action.

An empty database offers **New endpoint** and **Import configuration**. An empty selected collection or unfiled group explains that scope; other zero-result filters offer **Clear filters**. Filter and page requests show the existing loading skeleton. Below pagination, **Recent requests** is a secondary disclosure, open initially; collapse it to focus on endpoints or open the full request log from inside it. The disclosure uses existing log polling and Pause/Resume behavior and does not store a new preference.

### Collections and tags

Collections provide one optional folder-like grouping per endpoint. Tags are case-insensitive and many-to-many. Use the Collection dropdown and **Tags** filter in the endpoint toolbar to filter the registry. The Tags menu matches any selected tag and shows the number of saved endpoints assigned to each. Unassigned tags stay available in the editor and bulk assignment menu, but do not clutter the filter. Endpoint rows show the assigned collection and tags.

Select endpoint rows to expose **Move to collection** and **Add tags** in the bulk action bar. Deleting a collection does not delete its endpoints; their collection becomes empty. Tags can be reused across any collection. In the endpoint editor, **Add tag** creates/selects a tag for the current draft; **Save changes** persists its assignment. A tag created in an unsaved or cancelled draft can therefore exist without any assigned endpoints.

## 6. Environments and variables

Selecting an Environment changes the active Environment for the whole instance and applies immediately to ordinary mock traffic. Test runs keep their bound Environment. The migration creates **Development** as the default and active environment, preserving existing endpoint behavior.

1. Open the header environment switcher.
2. Select an environment to make it active immediately.
3. Open **Manage environments** to create, rename, duplicate, or delete environments.
4. Add variables with a key, value, and optional Secret state.

Secret values are encrypted at rest through Laravel's encrypted cast, displayed as `••••••••`, and never returned in plaintext by GET or duplicate API responses. Leave a masked secret value blank while editing to retain it. Duplicating an environment creates independent variable records, including independent encrypted secret copies.

The server keeps exactly one default environment. Deleting the active or default environment requires selecting a different replacement first.

### Endpoint availability

The endpoint editor lists every environment. Each row can inherit the endpoint state, permit matching, or disable matching in that environment. Inheritance stores no override. An endpoint is eligible only when its own Enabled switch is on and the active environment has no override or an enabled override. Environment selection never changes signature generation or ranking.

Every new request-log event records the active environment. Entries created before this feature show `—`.

## 7. Configure response pools

An endpoint can have one or more responses. Each response has:

- HTTP status from 100 through 599;
- response headers as a JSON object;
- delay in milliseconds, capped by `MOCK_MAX_DELAY_MS`;
- a positive integer weight;
- Static or Template body mode.

Selection probability is proportional to weight. For example, weights `1` and `3` produce approximately 25% and 75% selection over many calls. MockDeck does not persist generated records, so the builder intentionally does not create a locked `id` field. Endpoint selection counters are independent runtime state.

### Static body

Static text is returned exactly as stored. `$`, `{{`, and JSON-looking content have no special meaning. Set `Content-Type` explicitly when the caller requires one.

### Template body

Template mode parses JSON and renders it for every request. Successful templated responses default to `Content-Type: application/json` when that header is not configured. Preview and live serving share the same compiler and renderer.

## 8. Build a response template

In **Editor → Responses**, the Body mode control sits above the body canvas. Static text is sent as-is; switching to Template and back preserves its separate draft. Template keeps **Builder / JSON**, **Example**, Locale and Seed together. The compact Builder puts field identity/type first, configuration below, and nullable/reorder/delete controls last; nested objects and arrays retain the same controls. Use the drag handle or focus Move field up/down and press Enter. Narrow or deeply nested rows stack instead of widening the pane.

The **Preview — Sample data** surface is a generated sample. Its existing synthetic-context notice explains that request-context values are not captured traffic. **Regenerate** uses the current locale and seed: Fixed needs a value, Random generates fresh values and Request signature is deterministic for the supplied preview context. Rendering sample appears while it is pending. Byte count, render time, structured errors/warnings and quick fixes remain available. Previewing and switching views do not save a response or advance call/sequence state. A structure that Builder cannot represent keeps its JSON source and disables Builder.

Choose **Body → Template**. Set:

- **Builder** or **JSON** editor view;
- locale: `en`, `en_US`, `en_GB`, `fr_FR`, `de_DE`, `es_ES`, `it_IT`, or `ja_JP`;
- seed mode: Random, Fixed, or Request signature;
- an integer seed when Fixed is selected.

Validation and preview are debounced while editing. Review issue severity, JSON pointer, line/column, output bytes, and render time. Errors block Save; renamed-method warnings do not.

### Builder view

The builder represents simple object schemas or a list of objects. Start with the single empty row and add:

- **Faker.js** — choose a mapped catalog method; search is grouped by module and shows a sample;
- **String** — fixed or interpolated text;
- **Number** — fixed, random integer, or random float with bounds/decimals;
- **Boolean** — true, false, or random;
- **Date** — recent, past, future, between, or fixed, with output format;
- **Object** — collapsible nested child fields, up to six builder levels;
- **Array** — typed items, including objects, with fixed or ranged length.

Rows support nullable percentage, deletion, pointer controls, keyboard reordering, and catalog-driven argument fields. Raw JSON arguments are available when the guided fields are insufficient.

JSON text is the source of truth. Switching from Builder serializes with two-space indentation and row order. If JSON contains `$pick`, `$literal`, mixed interpolation, literal arrays, or another shape the builder cannot project losslessly, Builder is disabled and the JSON is never rewritten.

### JSON view and autocomplete

Type `$` in a token or `{{` inside a string to open catalog suggestions. Use Up/Down, Home/End, Enter or Tab, and Escape. Hovering or focusing an option exposes its sample. **Example** inserts a complete nested template.

The browser receives only catalog metadata. Parsing, validation, Faker calls, and rendering stay on the server.

## 9. Template language reference

### Typed calls

A string containing only a token returns its JSON-compatible type:

```json
{
  "id": "$number.int({\"min\":1,\"max\":100})",
  "enabled": "$datatype.boolean(100)",
  "name": "$person.fullName"
}
```

Numbers and booleans remain typed. Dates become ISO-8601 strings by default; unsupported function/symbol values are rejected. Inline arguments are comma-separated JSON values and are parsed as one JSON array.

### Interpolation

Use braces inside a larger string:

```json
{"message":"Hello {{person.firstName}}, order {{string.uuid}} is ready."}
```

Any number of tokens may appear in one string. Interpolated results are converted to text.

### Escapes

- `$$person.firstName` emits `$person.firstName`.
- `\{{person.firstName}}` emits literal `{{person.firstName}}`.
- `$100` and `$5.00` remain literal because they are not method-shaped tokens.
- A method-shaped unknown token is an error rather than silent text.

### Directive objects

```json
{
  "items": {
    "$repeat": {"min": 2, "max": 5},
    "$item": {
      "position": "$index",
      "sku": {"$faker": "string.alphanumeric", "$args": [{"length": 8}]},
      "tier": {"$pick": ["free", "pro"], "$weights": [3, 1]},
      "note": {"$maybe": 0.3, "$value": "{{lorem.sentence}}", "$else": null}
    }
  }
}
```

| Directive | Behavior |
|---|---|
| `$faker`, `$args`, `$format` | Long-form mapped Faker call. Date format is `iso`, `date`, `epochMs`, or `epochS`. |
| `$repeat`, `$item` | Emit an array using a fixed count or `{min,max}` range. |
| `$pick`, `$weights` | Select one value, optionally using matching positive weights. |
| `$maybe`, `$value`, `$else` | Emit the value with probability 0–1; else defaults to `null`. |
| `$literal` | Emit the nested JSON without processing tokens or directives. |

Inside `$repeat`, `$index` returns a typed zero-based integer and `{{$index}}` interpolates it into text. Any unsupported dollar-prefixed object key is a validation error.

### Renamed Faker.js methods

Legacy Faker.js names render through aliases and produce `RENAMED_METHOD` warnings with quick fixes:

| Legacy | Current |
|---|---|
| `name.*` | `person.*` |
| `address.*` | `location.*` |
| `datatype.uuid` | `string.uuid` |
| `datatype.number` | `number.int` |
| `datatype.float` | `number.float` |
| `internet.userName` | `internet.username` |
| `phone.phoneNumber` | `phone.number` |
| `company.companyName` | `company.name` |
| `person.findName`, `name.findName` | `person.fullName` |

The backend maps the supported Faker.js-shaped catalog to `fakerphp/faker` 1.24. It does not install `@faker-js/faker` or execute JavaScript templates.

### Safety and limits

Templates are parsed without `eval`, `new Function`, or a VM. Resolution uses a fixed module/method catalog and rejects `__proto__`, `constructor`, and `prototype`. Callback/unbounded helpers are blocked. `helpers.fromRegExp` is additionally bounded.

Default limits:

| Limit | Default |
|---|---:|
| Template size | 256 KiB |
| Template depth | 12 |
| Parsed nodes | 10,000 |
| Rendered nodes | 100,000 |
| `$repeat` per directive | 1,000 |
| Inline/long-form arguments | 4 KiB |
| Rendered output | 1 MiB |

Tune them with the `MOCK_TEMPLATE_*` variables in `.env.example`.

## 10. Seeds, locales, and regeneration

- **Random** does not explicitly seed the provider. Regenerate can produce different values.
- **Fixed** resets the provider to the configured integer at the start of every render.
- **Request signature** derives an integer from the matched request hash. The same normalized request produces the same output.
- **Locale** selects one of the server-supported FakerPHP providers.

The selected locale is applied to both preview and live serving. Seed settings are stored per response and are included in export/import.

## 11. Template validation and runtime failures

| Code | Meaning |
|---|---|
| `INVALID_JSON` | Correct JSON syntax or root shape. |
| `UNKNOWN_METHOD` | Choose a catalog method or suggestion. |
| `RENAMED_METHOD` | Alias works; apply the offered current name when convenient. |
| `BLOCKED_METHOD` | Method is intentionally unavailable for safety/boundedness. |
| `BAD_ARGS` | Correct arguments, seed, format, or directive structure. |
| `RESERVED_KEY` | Remove the unsupported dollar-prefixed key. |
| `LIMIT_EXCEEDED` | Reduce input depth/size/nodes/repeats/arguments/output. |

A runtime failure returns HTTP 500:

```json
{
  "error": "template_render_failed",
  "path": "/items/0/name",
  "token": "$person.unknown",
  "message": "Safe error description"
}
```

The response also contains `X-MockDeck-Template-Error: 1`. Logs record the error metadata, `templated`, and render time, but never the full rendered body.

## 12. Invoke a mock

Select **Copy mock curl** from an endpoint row. MockDeck replaces the source origin with `APP_URL` and preserves method, path, query, meaningful headers, and body.

Postman-style `{{name}}` placeholders in query values and headers use the **active Environment's current saved values when you click Copy**. Encoded query placeholders such as `%7B%7Bcid_login_id_stg%7D%7D` are decoded for lookup, then the resulting value is URL-encoded correctly. Bearer tokens and Basic credentials also resolve. Missing keys block copying with a notification naming the key; create it under Environments and retry. Secret values are returned only for that explicit copy action, rather than embedded in every endpoint row. The copied command contains the resolved credentials, so handle it accordingly. Copying does not modify saved requests, signatures, import exclusions or request bodies; literal captured request bodies remain literal.

The copied command uses `--data-raw` for literal body text, suppresses curl's automatic form Content-Type when the saved request has none, and disables URL globbing for literal braces/brackets. A GET request with a body keeps an explicit GET method. These transport controls ensure the command sends the request that was signed rather than introducing a different header, method, or local-file read.

```bash
curl 'http://localhost:18473/v1/items?limit=10' \
  -H 'X-Request-ID: example-001' \
  -H 'Content-Type: application/json' \
  --data '{"name":"Example"}'
```

Every returned response includes `X-Request-ID`. A caller-provided ID matching the accepted format is retained; otherwise MockDeck generates a UUID.

Serving preserves the selected response status, headers, and delay. No enabled match returns diagnostic JSON 404. A matched endpoint without responses returns diagnostic JSON 500. Request-normalization failures return diagnostic JSON 400.

## 13. Inspect the request log

Open **Request log**. Search by path, endpoint, or request ID, and filter by method, match, status family, endpoint, time range, and row limit. **Unmatched only** narrows to requests with match `none`; **Group repeats** collapses consecutive identical events.

Choose local or UTC timestamps and Compact or Comfortable density. Density is stored in the current browser. Expand a row to inspect canonical data, response selection, matching details, and nearest candidates. An unmatched row can be used to start a new endpoint from reconstructed cURL.

The row's **Copy request curl** control uses the shared clipboard behavior described in the [UI guide](UI_GUIDE.md#buttons). The reconstructed cURL contains method and URL only; add headers and body before using it.

Request event fields are recorded at request time. Endpoint names and nearest configured candidates use current configuration.

New request-log URLs replace configured sensitive query values with `[REDACTED]`; reconstructed cURL uses that logged URL. Matching and serving use the original values. Unlabelled query names such as `ref`, `id` and `session` remain visible unless configured as sensitive. Nginx access logs and older request events are not sanitized by this change.

Logs are flat JSON written to stdout and/or daily files. They are not stored in PostgreSQL. File reading is bounded across current and rotated logs, and malformed/partial lines are skipped.

## 14. Export and import configuration

Open **Import / export**.

### Export

1. Choose all endpoints, one collection, or one environment, then search/select endpoints or select all in that scope.
2. Keep **Redact request secrets** enabled for normal sharing.
3. Export the selected set.

Redaction removes configured authentication/cookie/API-key headers and sensitive query values. An affected endpoint exports disabled with `requires_secret_replacement: true`. Template text is exported exactly as stored and is not redacted. Environment secrets are always exported with a null value, even when request-secret redaction is disabled.

Environment-scoped export includes endpoints that inherit their state and endpoints with an enabled override; it excludes explicit disabled overrides.

### Import

1. Choose a `.json` MockDeck file.
2. Choose **Create only**, **Update by UUID**, or **Clone with new UUIDs**.
3. Preview. Preview performs no writes.
4. Review validation errors, exact-signature conflicts, overlap warnings, UUID actions, and redaction warnings.
5. Acknowledge warnings and apply. Apply rechecks the digest/conflicts under locks and writes atomically.

For Update by UUID, preview lists the recorded pre-import states. Undo restores changed existing endpoints and responses to their pre-import state, including responses removed by authoritative replacement. Newly created endpoints and separately created Environment variables are retained. Runtime counters are untouched. The confirmation lists the recorded states and retained created endpoints; undo appends rollback revisions.

Update-by-UUID merges responses by UUID. Enable response replacement only when the imported list should delete omitted local responses. Versions 1/1.0/1.1/1.2 remain supported; missing fields use backward-compatible defaults, with Weighted selection and no rules. Current exports use format `1.5`; version 1.3 retains its selection configuration while importing without field exclusions, path patterns, or faults.

CLI equivalents:

```bash
php artisan mockdeck:export --output=mockdeck.json
php artisan mockdeck:export --endpoint=<uuid> --output=subset.json
php artisan mockdeck:export --include-sensitive --output=private.json
php artisan mockdeck:import mockdeck.json --dry-run --json
php artisan mockdeck:import mockdeck.json --mode=upsert --acknowledge-warnings
```

See [CONFIG_IMPORT_EXPORT.md](CONFIG_IMPORT_EXPORT.md) for the complete document and conflict contract.

## 15. Version history, diff, and restore

Every endpoint and response edit that changes persisted fields stores the complete pre-save state. No-op saves do not create noise. Endpoint snapshots include collection, tag IDs, and per-environment overrides; response snapshots include body/template and selection behavior.

Open **History** in the endpoint editor or on a response row:

1. Select two stored versions to open a structural before/after diff.
2. Choose **Compare with current** on any revision to compare it with the live entity using the same viewer and response shape.
3. Review canonical-request changes in the canonical code surface, response body/template changes in JSON code surfaces, and organization changes as added/removed values.
4. Choose **Restore**, review the confirmation naming the version, and confirm. MockDeck applies that snapshot and appends a new revision with source `rollback`; it never mutates or deletes earlier history.

Revision summaries are intentionally short (for example, `renamed`, `priority 0→5`, or `response body changed`). The detailed viewer remains authoritative.

## 16. Asynchronous callbacks

Each saved response can send an independent HTTP request after its normal mock response has already been sent. Open the endpoint's **Callback** tab and select a response's **Enable callback** or **Edit callback** action. Enter an absolute HTTP(S) URL and select POST, PUT, PATCH, or DELETE. Add a JSON object of request headers and a JSON response template for the callback body. **Save callback** applies these settings without saving unrelated response edits. The main response's status, body, and latency do not depend on callback delivery. Add a response in the **Responses** pane in Editor first if the list is empty.

The callback runs in a dedicated background worker (`docker compose ps callback-worker`); stopped workers leave new jobs queued. Choose a fixed minimum delay, or set a larger maximum for a random range (up to 30 seconds). **Max attempts** includes the first delivery (1–5 total); non-2xx HTTP responses and network errors retry until the first success or this limit, waiting the configured backoff between attempts. Each attempt has a hard 100–10,000 ms timeout. Redirects do not count as success and are not followed automatically.

URL, headers, and JSON body support `{{env.KEY}}` plus `$request.method`, `$request.url`, `$request.body`, `$request.id`, `$request.json.field`, and `{{$request.method}}` interpolation. The JSON body also supports the same `$module.method`, `$repeat`, `$pick`, and other directives as response templating. Choose **Builder** for representable field-based JSON or **JSON** for context tokens and advanced directives; switching to JSON does not erase the body, and Builder is disabled when the body cannot be represented faithfully. The editor's JSON autocomplete and **Preview callback body** use the same shared Faker compiler/renderer. Request tokens are also available in ordinary response templates through their JSON editor. The preview uses synthetic request data, and a missing environment variable fails the callback attempt without changing the primary reply.

The Environment ID and request context are bound when the request is served. When the callback worker handles the job, it reloads the saved callback configuration and reads that Environment's current values. It resolves URL, headers and body once, before the initial delay and retries; retries reuse those resolved values. Disabling a callback stops enqueues from future mock calls but does not cancel delivery already queued, including when disabled through the shared save service. If the source response is deleted before the worker loads it, the job returns without delivery.

For example, set URL to `https://{{env.WEBHOOK_HOST}}/events`, header `X-Request: {{$request.method}}`, and body:

```json
{"requestId":"$request.id","method":"$request.method","name":"$person.firstName"}
```

To sign requests, enable **Sign requests**, set a secret (write-only after saving), and choose the header name (default `X-MockDeck-Signature`). Each signed delivery includes a UUID nonce and Unix timestamp to prevent replay attacks. MockDeck adds three headers:

| Header | Value |
|---|---|
| `X-MockDeck-Timestamp` | Unix timestamp (seconds since epoch) |
| `X-MockDeck-Nonce` | UUID v4 |
| `X-MockDeck-Signature` | HMAC-SHA256 hex digest (or your configured header name) |

The signature covers the canonical string `<timestamp>\n<nonce>\n<raw UTF-8 body bytes>`. To verify in PHP:

```php
$ts   = $_SERVER['HTTP_X_MOCKDECK_TIMESTAMP'] ?? '';
$nonc = $_SERVER['HTTP_X_MOCKDECK_NONCE'] ?? '';
$sig  = $_SERVER['HTTP_X_MOCKDECK_SIGNATURE'] ?? '';
$body = file_get_contents('php://input');

// Reject deliveries older than 5 minutes.
if (abs(time() - (int) $ts) > 300) { /* reject */ }

$expected = hash_hmac('sha256', "$ts\n$nonc\n$body", $secret);
if (!hash_equals($expected, $sig)) { /* reject */ }
```

Do not re-encode parsed JSON before computing the HMAC — use the raw request body bytes. Disabling signing removes all three headers entirely; it does not send an empty value.

Save callback changes before selecting **Test saved callback**. The action is blocked while callback settings are unsaved and shows the redacted saved target; it never silently saves a draft. This uses a synthetic request even when no matching request has ever been received. The inline result updates from Queued/Pending to status, HTTP code, and duration. Open **Callback log** to filter attempts by method, status, time, request ID, or target. A callback log row links to its triggering request; the request detail links back to callback attempts. **Resend** creates a new attempt using the stored resolved target, method, headers and body, signing with the current settings rather than re-resolving Environment values. It never mutates the original row or replays the primary response.

Attempt payloads, URLs, and job context may contain environment secrets: MockDeck encrypts stored resolved fields, omits them from callback-log API reads and portable exports, and protects callback endpoints with dashboard access. Keep `APP_KEY` private. MockDeck validates callback URLs against private/reserved IP ranges (RFC-1918, loopback 127.x, link-local 169.254.x, IPv6 ::1 and fc00::/7) to prevent server-side request forgery when a bare IP literal is used as the target. Hostname targets are not SSRF-hardened at the application layer — apply egress firewall rules at the network layer (Docker network policy or cloud security group) to prevent hostname-based SSRF.

## 17. Protected APIs

### Protected template endpoints

The dashboard uses the following protected template endpoints and organization APIs:

| Method and path | Purpose |
|---|---|
| `GET /api/faker-catalog` | Mapped catalog, return types, samples, aliases, and argument hints; supports ETag. |
| `POST /api/response-templates/validate` | Parse/validate template and return structured issues. |
| `POST /api/response-templates/preview` | Render output and return bytes, render time, and issues. |
| `GET/POST/PATCH/DELETE /api/collections` | Manage endpoint collections. |
| `GET/POST/PATCH/DELETE /api/tags` | Manage case-insensitive endpoint tags. |
| `GET/POST/PATCH/DELETE /api/environments` | Manage environments; secret values are masked. |
| `POST /api/environments/{id}/duplicate` | Create an independent environment and variable copy. |
| `GET/POST/PATCH/DELETE /api/environments/{id}/variables` | Manage write-only secret and public variables. |
| `GET/PUT /api/active-environment` | Read or switch the global active environment. |
| `PATCH /api/endpoints/{id}/organization` | Update collection, tags, and environment overrides. |
| `GET /api/{endpoints|responses}/{id}/revisions` | List immutable revisions newest first with summaries. |
| `GET /api/{endpoints|responses}/{id}/revisions/{a}/diff/{b}` | Structurally diff two stored versions. |
| `GET /api/{endpoints|responses}/{id}/revisions/{revision}/diff/current` | Diff one version against live state. |
| `POST /api/{endpoints|responses}/{id}/revisions/{revision}/restore` | Restore as a new rollback revision. |
| `GET /api/imports/{batch_id}` | Preview the entities in a reversible import batch. |
| `POST /api/imports/{batch_id}/undo` | Restore every recorded pre-import state atomically. |
| `GET/PATCH /api/responses/{id}/callback` | Read masked callback config or save changes as a new response revision. |
| `POST /api/responses/{id}/callback/test` | Queue a synthetic test delivery. |
| `GET /api/callback-attempts` | Filter recent attempt metadata; `target` is the response's current saved callback URL or `[response deleted]`, not the recorded destination. |
| `POST /api/callback-attempts/{id}/resend` | Queue a new attempt using that attempt's resolved request. |

They require dashboard access and are intended for the built-in editor, not as unauthenticated public APIs.

The callback-attempt API's `target` can still contain Environment tokens because it is the response's current saved callback URL. The dashboard's **Recorded target** instead shows the attempt's stored destination through the existing redactor. The API never returns resolved headers or body; its `target` is not historical resolved-request evidence.

## 18. Operations and validation

For local startup or TLS problems, use [HTTP/HTTPS setup and troubleshooting](HTTPS.md#troubleshoot-connection-and-certificate-failures). A refused connection or Nginx certificate-load failure occurs before mock matching; Chrome/curl trust failures require the issuing CA in the client trust store. Certificate-only fixes need Nginx validation/recreation, not an application image rebuild.

```bash
make up                 # build, start, and wait for services
make health             # verify /up
make logs               # follow app and nginx logs
make shell              # shell in the running app container
make down               # stop services without deleting named volumes
make validate           # Compose, token, frontend, build, Composer, Pint, PHPUnit
make format             # apply Pint to the bind-mounted working tree
```

The app runs migrations on container startup when `RUN_MIGRATIONS=true`. Before pushing, run `make format` followed by `make validate`.

Git must retain the `.gitignore` placeholders under `storage/framework/cache/data`, `storage/framework/sessions`, `storage/framework/views`, and `storage/logs`. Without them, a clean checkout can fail during Composer `package:discover` with `Please provide a valid cache path.`

See [VALIDATION.md](VALIDATION.md) for complete automated and manual release checks.

## 19. Current limitations

- Endpoint matching supports five coarse header policies plus exact-name query/header exclusions and optional single-segment path parameters. Arbitrary body exclusions are not implemented.
- Upstream origin is intentionally excluded from signatures.
- Response selection supports weighted random, environment-scoped sequences, and request conditions. Scenario scripting remains outside this wave.
- Response templates serve JSON only; request-context interpolation is supported in the JSON editor.
- Builder is intentionally a lossless subset of the JSON template language.
- Recording/proxying and further third-party format adapters (WireMock, Mockoon, Hoverfly) remain planned. OpenAPI 3.0 import/export is described in [OpenAPI import and export](OPENAPI_IMPORT_EXPORT.md). Verification assertions operate independently of request-log retention; filtered assertions can be indeterminate when bounded call data is insufficient.

For implementation boundaries, read [ARCHITECTURE.md](ARCHITECTURE.md). For UI changes, read [UI_GUIDE.md](UI_GUIDE.md).

## 20. Request context in ordinary response templates

Response Body → Template → JSON accepts `$request.method`, `$request.url`, `$request.body`, `$request.id`, `$request.json.<dotted.path>`, and `{{env.KEY}}`. For example:

```json
{"requestId":"$request.id","userId":"$request.json.user.id","message":"Hello {{$request.method}}","region":"{{env.REGION}}"}
```

The live response uses the matched incoming request, the same request ID returned in `X-Request-ID`, and environment values active when rendering. Missing JSON paths return JSON null. A misspelled request field is a save-time validation error. Missing environment variables remain render-time errors.

Request body context is limited to 64 KiB. Above that bound the body and JSON tokens return null, the rest of the template still renders, and Logs records a warning with the request ID and byte limit. The original request remains available to matching; this limit applies to template context capture.

Preview uses synthetic request samples, visibly labelled beside its output, rather than captured traffic. Environment references use the active environment; previews referencing secret variables are hidden. The same sample builder serves callback preview/test. Context tokens are deliberately JSON-editor-only in Wave 1; Builder is disabled without rewriting the template. Existing static bodies remain literal, and context-free templates retain their rendering behavior. Templates remain text fields in configuration transfer; this track requires no migration or new portable fields.

## 21. Sequence and rule-based response selection

Open an endpoint and use the Configured responses selection controls. Existing endpoints remain **Weighted**: one response is deterministic, and multiple responses retain the existing relative-weight algorithm.

**Selection settings are a draft until Save selection.** Editing a response body still uses that response form's Save action. The selection preview describes draft configuration without consuming a request or advancing a counter.

### Sequence

Choose Sequence, drag response handles or use their Earlier/Later keyboard buttons, and save. Positions are contiguous and zero based internally; the UI labels them from one. Choose On exhaust:

- Repeat last: continue returning the final response.
- Loop: start again at the first response.
- Not found: return diagnostic HTTP 404 with `reason: sequence_exhausted`.

Runtime state is independent per endpoint and environment. The readout shows the next call position for the active environment. Reset sequence confirms that environment and resets its position only; lifetime match count and other environments are retained. Saving/reordering configuration also retains runtime position, so explicitly reset when restarting a test scenario. Adding responses appends sequence positions; deletion closes the gap.

Use **Selection & pool** at the top of Responses to jump directly to selection settings without losing body drafts. **Response editor** jumps back. Saved-weight percentages are rounded and describe only saved weights; an unsaved weight change is not reflected until the response is saved. Reorder buttons are always on Sequence/Rule rows alongside Edit and More; drag remains available. Rule mode puts Default / fallback and Conditions directly on each row, without first opening metadata Details. Details still contains saved body/metadata and History.

### Rule-based

The request must first match this endpoint by method, path/query, retained headers and body; rules then choose among its responses. A rule cannot make a different request match. To vary a header or query value, exclude it in Matching first, then choose the response with a rule.

Choose Rule-based and expand Conditions on a response. A condition chooses Header, Query, or Body JSON path, a field name, an operator, and a value. Body paths use dotted syntax such as `user.id`. Header matching is case-insensitive by name. Operators are Equals (exact scalar text), Contains (substring), Regex (PHP regular expression with delimiters such as `/approved/i`), and Exists (no value needed). JSON booleans compare as `true` or `false`; missing fields do not match except that Exists reports their absence as false.

All conditions on one response are combined with AND. Rule-bearing responses are tried by their lowest condition priority, lower first. Dragging responses renumbers their condition priorities globally; priorities can also be edited directly. Ties use existing response weight descending, then stable UUID. The first full match wins. Unruled responses are not competing conditions. Exactly one **Default / fallback** response is required; selecting one clears the other draft default, and saving updates the pool atomically. The fallback's own conditions are not evaluated.

The selection preview lists the ordered conditions and fallback badge. Missing fallback, invalid priority/order, or invalid regex blocks saving with inline feedback. Deleting the saved fallback names its consequence in confirmation and remains blocked until a different fallback has been selected and saved; the editor never saves a rule pool without one.

### History and transfer

Selection fields and conditions are configuration and are versioned. Restoring an older sequence position shifts sibling response positions with rollback revisions; restoring a fallback can clear the sibling fallback with a revision. Invalid rule configuration restores are rejected atomically. Pre-Wave-1 endpoint snapshots default to Weighted and pre-Wave-1 response snapshots default to no rules. Counters/positions are runtime state and are never restored by history.

Current native exports use 1.5 and include modes, order, default flags, conditions, matching exclusions/path patterns, and response faults. Old 1–1.2 files retain Weighted behavior. New imports and clones have no call state until matched; upserts preserve destination runtime state. See [Verification API](VERIFICATION_API.md) for token-authenticated CI assertions and runtime resets.

### Saving endpoint and response drafts

On an existing endpoint, **Save changes** validates request, matching and organization settings before saving response/selection/callback drafts. A preflight rejection leaves all drafts unsaved. The response drafts then commit in their own transaction, followed by the endpoint save with validation again. These saves are not atomic across both components: another editor can create a conflict between preflight and the endpoint save, leaving the response changes saved and the request settings unsaved.

The save result lists **Request and matching**, **Organization and Environment overrides**, **Response selection**, each changed **Response #&lt;id&gt;** and **Callback for response #&lt;id&gt;**, or **New response**, with **Saved**, **Not saved**, **Needs attention** or **No changes**. Only committed scopes are marked Saved; later edits invalidate their previous result. Correct highlighted fields and retry. A missing acknowledgement shows **Save result could not be confirmed. Check the saved configuration before trying again.** Check saved configuration first: retrying a new response after an unacknowledged commit can create another response.

Inline title rename and collection/tag creation commit immediately outside global Save; assigning the collection or tags remains an endpoint draft. There is still no autosave or draft recovery. Unsaved edits remain in memory only.

An untouched Add response form does not create another response. **Add response** / **Update response** and **Save selection** remain available to save their respective sections directly. Validation errors keep the page and remaining drafts visible; correct the inline message and retry.

### Finding callback configuration

Open an existing endpoint's **Callback** tab, then choose **Enable callback** or **Edit callback** on its compact response row. The selected response opens Delivery settings; expand **Retry policy** and **Signing** for secondary settings. Save with **Save callback** or the global **Save changes**. The Responses pane in Editor contains status, weight, delay, headers, body, and the collapsed Fault injection settings. Add a saved response first if the callback list is empty. The response row's overflow menu also offers a shortcut to its callback settings.


## 22. Field exclusions and path parameters

Open **Matching** and toggle **Exclude** beside a parsed query parameter or a header inside **Header matching details**. Query names are exact and case-sensitive; header names are normalized to lowercase. Every repeated occurrence of an excluded query name is removed from the signature. The parsed rows remain visible and marked as excluded. Coarse header policies and transport-header exclusions still apply; their individual toggles are disabled using the same treatment as overridden cookie/auth controls. Redundant saved exclusions are labelled and remain available if the coarse policy is later turned off.

The short exclusion hint is dismissible and is retired instance-wide after the first exclusion is configured. There is no standing limitation banner. Empty exclusion lists preserve the previous canonical bytes and signature.

In **Request**, enable **Use path parameters**. Click a segment chip to convert a literal segment into a named parameter, and edit its name inline. Click again to restore a literal segment. A complete segment such as `{id}` matches one nonempty URL segment; `/users/{id}` matches `/users/42` and `/users/abc`, but not `/users/42/orders`. Names must start with a letter or underscore, contain only letters/numbers/underscores, and be unique in that path. Encoded values are captured after splitting the URL path into segments.

This is hybrid exact-request matching: only parameterized path segments are wildcards. Method, retained query parameters, retained headers, and body still match exactly through canonical hashing. V6 hashes the configured pattern path, never an individual captured path. A literal path wins over a parameterized path at equal priority; higher priority can override that preference. Endpoints without either feature retain their existing signature version and canonical hash.

In Response Template → JSON, use `$request.path.id` or inline `{{$request.path.id}}`. Callback bodies and targets use the same resolver. Missing captures return null in JSON templates. Editor previews provide visibly labelled synthetic values such as `sample_id`; response and callback previews include current valid path drafts, while **Test saved callback** uses saved configuration. These context expressions remain JSON-editor-only; the visual Builder is not expanded to represent them.

```json
{"userId":"$request.path.id","message":"Hello {{$request.path.id}}"}
```

Exclusions and the pattern flag are configuration: revisions and native format 1.4 preserve them. Restoring older snapshots or importing older documents defaults to no exclusions and literal paths. The pattern is stored in the existing request cURL, not in runtime call state.

## 23. Inject primary-response faults

Edit a response in **Response**, expand **Fault injection**, and enable it. Choose a type and a probability from 0–100%. Zero never applies; 100 always applies. Faults compose with Weighted, Sequence, and Rule-based selection. A selected faulted call still increments the verification count and enters the retained-call buffer.

| Type | Effect |
|---|---|
| Delay | Wait the configured minimum, or a random inclusive min/max interval, then return the normal response. This is additional to the normal response delay. |
| Malformed body | After rendering, replace JSON with `{"mockdeck_fault":` or XML with `<mockdeck-fault>`. Saving requires a JSON/XML Content-Type, including `+json`/`+xml`; templates default to JSON. |
| Truncated body | After rendering, return exactly the first `floor(byte_length / 2)` bytes. A multibyte character may be split. This truncates bytes and does not guarantee every possible input becomes invalid syntax. |
| Timeout (long delay) | The same bounded delay, labelled as an approximation. Selecting it suggests 60,000 ms; choose a delay longer than the client timeout. |

Delay fields reuse the callback fixed/range pattern: leave maximum blank for a fixed duration. Fault delays are bounded at 120,000 ms. nginx's default 60-second upstream timeout and PHP-FPM/proxy limits may finish first. This does not guarantee an indefinite hang. TCP connection reset is not offered because PHP-FPM cannot reliably reset the client connection owned by nginx.

Template Preview shows normal rendered content. Faults apply only when serving a live matched request. Logs marks injected effects with `fault_applied` and their extra `fault_delay_ms`. The declared Content-Type is retained; an explicitly configured Content-Length is corrected for changed body bytes. No-fault responses preserve normal response behavior. Fault settings travel through response drafts, global save, history, and format 1.4; old snapshots/imports default to disabled faults.

## 24. Verify calls from CI

Use the separate token-authenticated [Verification API](VERIFICATION_API.md) to read call counts, assert counts and request predicates, and reset runtime state before a test run. Generate the instance token with `php artisan mockdeck:api-token`; use `--rotate` to replace it and invalidate the previous token. A dashboard session cookie alone grants no access.

Unfiltered assertions use the exact lifetime count since reset. Each endpoint/environment also retains at most 20 bounded call digests. Conditional assertions use the same header/query/body-JSON predicate grammar as response rules and report uncertainty when discarded or omitted information prevents proving the expected count. Reset before a focused scenario and inspect the returned message in CI. API resets clear counts, sequence positions, last-match timestamps and digests without changing endpoint/response configuration.

## Import a Postman collection

Open **Import / export → Postman** and upload a **v2.1** collection JSON file. Preview shows the title, request/folder/warning counts, flattened Collection, action and saved-response count for every request. Expand each warning disclosure to review auto-excluded header/query variables, untranslated auth, skipped scripts, raw-body fallbacks and stale examples. Use **Mask detected secrets** before confirmation when credentials are detected. Warnings do not block a valid Postman import.

Create only skips existing correlation keys; Update matching replaces the matched request and response pool with one undoable revision batch; Clone always creates another endpoint. Folder names flatten with ` / `; root requests use the collection title. Whole path variables become `{name}` parameters; request-body variables remain literal. Saved examples become equal-weight responses (Template when supported response variables are present), with their imported names in **Details**. Zero examples means zero responses until you add one.

Renaming/moving an item or changing its method/path breaks future correlation. Update replaces local response templates, rules, callbacks and faults; runtime counters are preserved. **Undo this import** follows the restoration and retention boundaries in [Export and import configuration](#14-export-and-import-configuration). Postman export is not included. Expand the optional Environment-file upload to supply candidate values, review/create missing variables in a chosen Environment, then choose Exclude (default) or Resolve for matching fields. Exclude keeps the field out of matching. Resolve substitutes the selected Environment's current value into the signature at preview time and does not follow later changes. Saved response `{{name}}` tokens use active-Environment `{{env.name}}` interpolation, and supported Postman dynamic variables use the shared Faker catalog. See [Postman import](POSTMAN_IMPORT.md) for auth/body support and all mapping boundaries.


## MCP server and isolated agent tests

Connect an agent to `/mcp` with a locally issued MCP bearer. Issue/revoke credentials through the [MCP credential lifecycle](MCP.md#credential-lifecycle-cli), using `make artisan ARGS="..."`. Dashboard cookies and verification API tokens cannot authorize MCP. Grants are explicit: read, write, verify, cleanup. The [MCP guide](MCP.md#p0-tool-reference) documents every tool, a tested local PHP client, full workflow, URL selection and troubleshooting.

Use the read-only [`preview_template` tool](MCP.md#read-only-template-preview) for a raw template or owned saved response. It reuses dashboard validation and sample labels, resolves variables from the run-bound Environment, and does not save the preview or change configuration, counters or revisions.

MCP create/update accepts the same Weighted, Sequence and Rule-based selection modes as the dashboard. Per-response fault settings also expose the existing Delay, Malformed body, Truncated body and Timeout (bounded long delay) options. See [MCP fault configuration](MCP.md#primary-response-fault-configuration) for fields and validation. Use `peek_next_response` to inspect the next Sequence response without advancing its run-scoped cursor. See [selection inputs and dry-run updates](MCP.md#sequence-and-rule-based-response-selection).

Start a test run, create mocks, then route the application using `X-MockDeck-Test-Run: <public UUID>` or the base URL `http://localhost:18473/_mockdeck/run/<public UUID>`. A miss never falls back to ordinary mocks or another run. Each run uses a bound environment without switching the dashboard environment. HTTP and trusted HTTPS use the existing deployment setup. See [routing isolated HTTP requests](MCP.md#routing-isolated-http-requests).

Use exact counters for unfiltered assertions. Recent verification evidence is capped at 20 calls; filtered assertions can return `INCONCLUSIVE_EVIDENCE`. Reset clears only the run’s runtime state. Finish closes it and optionally deletes only its mocks. MCP changes are inspectable through the returned run History URL using the existing timeline/diff component; those redacted runtime snapshots are read-only and excluded from portable configuration. Run UUIDs grant routing access, so keep them private. Hosting MockDeck locally does not remove a cloud agent provider’s own external dependencies.

Use [`preview_postman_import` then `apply_postman_import`](MCP.md#apply-a-postman-import-to-a-test-run) to import reviewed Postman fixtures into an agent's test run. Preview needs read; apply needs write and an idempotency key. Imported endpoints use the same isolated header/prefix routing as other MCP mocks. Scripts remain inert, Environment variables are not auto-created, and folder Collections remain shared metadata.

Environment edits remain in the current page's drafts when you switch between Environments. Save name and each variable separately; saving one variable keeps other edits. Invalid values are announced beside the field. Stored secrets are never loaded into the editor; a blank existing secret keeps its saved value.

Response and Callback lists show response IDs, saved-example labels and short body summaries. Selection saved/unsaved status reflects actual changes. Callback attempt details show the recorded destination, sanitized failure and retry/resend lineage, even after callback settings change. Response/request scope chips can be removed independently.

Documentation has search and a section picker that remain available while reading. Import update previews show Before/After changes and response-pool consequences; the download offered before importing follows the export scope and redaction settings above it.

## Using the upgraded workbench

Use the rail to move between Endpoints, Logs, Import/export, Environments and Documentation. Endpoint **Editor** contains Request and Matching, alongside Responses. **Callback** selects a response and edits only its callback; **Settings** contains endpoint organization, priority and Environment availability. Existing deep links continue to work.

In Logs, select a request row or an Attempt button to inspect recorded evidence. Wide screens retain the list beside the inspector. Narrow screens show the inspector alone; **Back to list** restores the selected row. Opening details pauses refresh; manually pausing remains a separate choice. The displayed filters and retention limits still apply. Copy is not a replay; Resend explicitly queues a captured callback delivery.

In Environments, **Selected for editing** is not **Active**. Only the header Environment switcher changes the instance-wide active Environment for ordinary traffic; runs retain their own binding. Save each variable independently. Leave a secret value blank to retain it. On narrow screens each variable stacks vertically with visible field labels.

Import/export keeps its existing workflow: select source/options, **Preview import**, review actions and warnings, acknowledge required consequences, then confirm. Export, Import and Review plan links navigate those sections. History comparisons and existing restore safeguards remain available; run history is read-only. Nothing in the redesign adds autosave or browser draft storage.
