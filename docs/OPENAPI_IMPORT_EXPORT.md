# OpenAPI import and export

MockDeck imports OpenAPI **3.0.x JSON** documents as mock endpoints and exports mock endpoints as an OpenAPI **3.0.3** document. Swagger 2.0, YAML and OpenAPI 3.1 are not supported.

## Import

Dashboard: **Import / Export → Import → OpenAPI**, choose a `.json` file, review the plan, then apply. The two-phase preview/apply contract (SHA-256 digest verified on apply) is the same as for native and Postman imports.

### Mapping

| OpenAPI | MockDeck |
|---|---|
| Each `paths` operation | One endpoint (name from `operationId`, else summary, else `METHOD /path`) |
| First tag | Collection (untagged operations use the spec `info.title`) |
| `servers[0].url` | Request origin; `{variables}` use their `default`, unresolved ones become `example`, trailing slash stripped |
| Path parameters (`{id}`) | A whole-segment `{name}` (letters, digits, underscores) stays a wildcard segment, so `/users/{id}` matches any id, and path-parameter matching is enabled. Partial segments (`/files/{name}.json`), names with hyphens and repeated names cannot be wildcards: they are replaced by the example (or the parameter name) and match that literal path, with a warning |
| Query / header parameters | Added to the request using the example or schema default, else the parameter name |
| Path-level `parameters` | Inherited by every operation; an operation parameter with the same `in` + `name` overrides it |
| JSON `requestBody` example | Request body |
| `responses` | One saved response per status code; `default` becomes `200`; codes outside 100–599 are skipped with a warning |
| Named `examples` | One saved response per example, labelled with the example name; otherwise the inline `example` is used |
| Operation with no usable response | A placeholder `200` response plus a warning |
| `security` / `securitySchemes` | Warning only; no credentials are created |

### `$ref`

Only local references (`#/components/...`) are resolved, including JSON Pointer escapes (`~0`, `~1`). External references (`http://…`, `./file.yaml`), circular references and unresolvable pointers fail the import with a validation error.

### Modes and re-import

Each operation gets a correlation key, `<method>:<path template>` (for example `get:/users/{id}`), stored in the endpoint's `external_source`.

- **Create only** skips operations whose key already exists.
- **Update matching** matches by key and replaces the saved response pool; a revision is recorded.
- **Clone** always creates new endpoints.

Documents larger than `mock.portable_config.max_bytes` (2 MiB by default) are rejected.

## Export

Dashboard: **Import / Export → Export → OpenAPI**, for all endpoints or the selected ones. The download is `openapi-export-YYYYMMDD.json`.

- Endpoints on the same path are grouped under one path item, one operation per method.
- `servers` comes from the endpoints' scheme, host and port; the path stays on the `paths` key.
- Path-parameter endpoints are exported with a `{name}` path template and matching `parameters`, so an import followed by an export keeps `/users/{id}`.
- Operation `summary` and `operationId` come from the endpoint name; the collection becomes the tag.
- Saved responses become `responses` examples: JSON bodies are decoded, other types stay strings. `external_label` is the example key; unlabeled responses get `example_<status>_<n>`. Empty bodies are skipped, and an endpoint with no responses gets a placeholder `200`.
- Runtime state, credentials and response-selection rules are not part of the OpenAPI output; use the native format for a lossless backup.

## MCP

`preview_openapi_import` (`read`) and `apply_openapi_import` (`write`, requires `idempotency_key`) take the raw document text in `document` plus optional `mode` and `mask_secrets`, and behave like the Postman tools. `export_openapi` (`read`) returns the owned run's mocks as an OpenAPI 3.0.3 `document` using the same exporter as the dashboard. It is read-only, redacts secrets, covers at most 200 mocks (`truncated` reports when more exist; `mcp.export_max_mocks` overrides the cap) and fails with `VALIDATION_ERROR` above the upload size limit. See [MCP.md](MCP.md).
