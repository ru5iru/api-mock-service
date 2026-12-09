<div class="transfer-workspace">
    <nav class="response-workspace-links" aria-label="Configuration workflow">
        <a href="#export-heading">Export</a><a href="#import-heading">Import</a><a href="#preview-heading">Review plan</a>
    </nav>
    <div class="transfer-grid">
        <section class="card transfer-card transfer-export" aria-labelledby="export-heading">
            <div class="transfer-endpoints">
            <div class="card-heading tight">
                <div>
                    <h2 id="export-heading" tabindex="-1">Choose endpoints</h2>
                    <p>Download every endpoint or choose a portable subset.</p>
                </div>
            </div>

            <div class="transfer-filter-row">
            <div class="export-scope-grid">
                <label class="field">
                    <span class="sr-only">Export scope</span>
                    <select class="ui-select" wire:model.live="exportScope">
                        <option value="all">All endpoints</option>
                        <option value="collection">One collection</option>
                        <option value="environment">One environment</option>
                    </select>
                </label>
                @if ($exportScope === 'collection')
                    <label class="field"><span class="sr-only">Collection</span><select class="ui-select" wire:model="exportCollectionId"><option value="">Choose collection</option>@foreach($collections as $collection)<option value="{{ $collection->id }}">{{ $collection->name }} ({{ $collection->endpoints_count }})</option>@endforeach</select></label>
                @elseif ($exportScope === 'environment')
                    <label class="field"><span class="sr-only">Environment</span><select class="ui-select" wire:model="exportEnvironmentId"><option value="">Choose environment</option>@foreach($environments as $environment)<option value="{{ $environment->id }}">{{ $environment->name }}</option>@endforeach</select></label>
                @endif
            </div>
            @if ($exportScope === 'environment')
                <div class="info-note"><strong>Inherited endpoints are included</strong><p>An endpoint with no override for the selected environment is included. Only an explicit disabled override excludes it.</p></div>
            @endif

            <label class="search-field transfer-search">
                <span class="sr-only">Search endpoints to export</span>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none">
                    <path d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
                <input type="search" wire:model.live.debounce.250ms="exportSearch" placeholder="Search endpoints…">
            </label>

            </div>
            <div class="selection-toolbar">
                <strong>{{ count($selectedEndpointUuids) }} of {{ $endpointTotal }} selected</strong>
                <span>
                    <button class="text-button" type="button" wire:click="selectAll">Select all</button>
                    <button class="text-button" type="button" wire:click="clearSelection" @disabled($selectedEndpointUuids === [])>Clear</button>
                </span>
            </div>

            <div class="config-endpoint-list" aria-label="Endpoints available to export" wire:loading.class="is-loading" wire:target="exportSearch">
                @forelse ($endpoints as $endpoint)
                    <label class="config-endpoint-option" wire:key="export-endpoint-{{ $endpoint->uuid }}">
                        <input type="checkbox" value="{{ $endpoint->uuid }}" wire:model.live="selectedEndpointUuids">
                        <span class="method-badge method-{{ strtolower($endpoint->method) }}">{{ $endpoint->method }}</span>
                        <span>
                            <strong>{{ $endpoint->displayName() }}</strong>
                            <small>{{ $endpoint->requestTarget() }} · {{ $endpoint->responses_count }} {{ Str::plural('response', $endpoint->responses_count) }}</small>
                        </span>
                    </label>
                @empty
                    <div class="mini-empty-state">
                        <strong>{{ $exportSearch === '' ? 'No endpoints available' : 'No endpoints match this search' }}</strong>
                        @if ($exportSearch !== '')
                            <button class="text-button" type="button" wire:click="$set('exportSearch', '')">Clear search</button>
                        @else
                            <a class="text-link" href="{{ route('dashboard.endpoints.create') }}" wire:navigate>Create an endpoint</a>
                        @endif
                    </div>
                @endforelse
            </div>
            @error('selectedEndpointUuids') <p class="field-error" data-error-for="{{ 'selectedEndpointUuids' }}">{{ $message }}</p> @enderror

            </div>
            <div class="transfer-export-options">
            <div class="card-heading tight"><h2>Export options</h2><span class="ui-badge">JSON</span></div>
            <div class="transfer-options-content">

            <div class="segmented-control" role="group" aria-label="Export format">
                <button type="button" wire:click="selectExportFormat('native')" aria-pressed="{{ $exportFormat === 'native' ? 'true' : 'false' }}">Native</button>
                <button type="button" wire:click="selectExportFormat('openapi')" aria-pressed="{{ $exportFormat === 'openapi' ? 'true' : 'false' }}">OpenAPI</button>
            </div>

            @if ($exportFormat === 'openapi')
                <p class="transfer-format-note">Exports paths and mock responses as an OpenAPI 3.0.3 document. Import this file into API clients, documentation tools, or any OpenAPI-compatible tool.</p>
            @else
            <label class="toggle-row transfer-toggle">
                <span>
                    <strong>Redact request secrets</strong>
                    <small>Replaces authentication, cookies, API-key headers, and sensitive query values. Endpoints with replaced secrets are exported disabled and remain disabled after import.</small>
                </span>
                <input type="checkbox" wire:model.live="redactSecrets">
            </label>

            @if ($redactSecrets)
                <button class="text-button disclosure-button {{ $showRedactionPreview ? 'is-open' : '' }}" type="button" wire:click="$toggle('showRedactionPreview')" aria-expanded="{{ $showRedactionPreview ? 'true' : 'false' }}" aria-controls="redaction-preview">
                    <x-disclosure-chevron /> Preview redactions
                </button>
                @if ($showRedactionPreview)
                    <div id="redaction-preview" class="redaction-preview" aria-live="polite">
                        <strong>Values replaced with <code>REDACTED</code></strong>
                        <ul>
                            <li>Authorization, cookies, API keys, and configured sensitive headers</li>
                            <li>Token, API-key, and other configured sensitive query parameters</li>
                        </ul>
                    </div>
                @endif
            @else
                <div class="validation-panel error-panel" role="alert">
                    <strong>File will contain secrets – store it securely.</strong>
                    Unredacted request credentials remain readable in the JSON file.
                </div>
                <label class="confirmation-row">
                    <input type="checkbox" wire:model="confirmSensitiveExport">
                    <span>I understand this export may contain credentials.</span>
                </label>
            @endif
            @endif
            @error('redactSecrets') <p class="field-error" data-error-for="{{ 'redactSecrets' }}">{{ $message }}</p> @enderror
            @error('export') <p class="field-error" data-error-for="{{ 'export' }}">{{ $message }}</p> @enderror

            @if ($exportFormat === 'openapi')
            <div class="export-facts">
                <div><strong>Included</strong><span>Paths, operations, request bodies, and mock response examples</span></div>
                <div><strong>Not included</strong><span>Mock rules, environment overrides, and application credentials</span></div>
                <div><strong>Filename</strong><code>openapi-export-{{ now()->utc()->format('Ymd') }}.json</code></div>
            </div>
            @else
            <div class="export-facts">
                <div><strong>Included</strong><span>Endpoints, responses, collections, tags, environments, and non-secret variables</span></div>
                <div><strong>Not included</strong><span>Request logs and application credentials</span></div>
                <div><strong>Filename</strong><code>mockdeck-export-{{ now()->utc()->format('Ymd') }}.json</code></div>
            </div>
            @endif

            <div class="form-actions transfer-actions">
                <span class="disabled-tooltip" title="{{ $selectedEndpointUuids === [] ? 'Select at least one endpoint to enable this export.' : '' }}">
                    <button class="button button-secondary" type="button" wire:click="exportSelected" wire:loading.attr="disabled" wire:target="exportSelected" @disabled($selectedEndpointUuids === [])>
                        Export {{ count($selectedEndpointUuids) }} selected
                    </button>
                </span>
                <button class="button button-primary" type="button" wire:click="exportAll" wire:loading.attr="disabled" wire:target="exportAll" @disabled($endpointTotal === 0 || ($exportScope === 'collection' && $exportCollectionId === '') || ($exportScope === 'environment' && $exportEnvironmentId === '')) title="{{ $endpointTotal === 0 ? 'Create an endpoint before exporting.' : '' }}">
                    {{ $exportScope === 'all' ? 'Export all endpoints' : 'Export current scope' }}
                </button>
            </div>
            </div>
            </div>
        </section>

        <section class="card transfer-card transfer-import" aria-labelledby="import-heading">
            <div class="card-heading tight">
                <div>
                    <h2 id="import-heading" tabindex="-1">Import configuration</h2>
                    <p>Validate the file and preview every change before writing.</p>
                </div>
            </div>

            <div class="segmented-control" role="group" aria-label="Import format">
                <button type="button" wire:click="selectFormat('native')" aria-pressed="{{ $format === 'native' ? 'true' : 'false' }}">Native</button>
                <button type="button" wire:click="selectFormat('postman')" aria-pressed="{{ $format === 'postman' ? 'true' : 'false' }}">Postman</button>
                <button type="button" wire:click="selectFormat('openapi')" aria-pressed="{{ $format === 'openapi' ? 'true' : 'false' }}">OpenAPI</button>
            </div>
            <form wire:submit="preview">
                <div class="field">
                    <label for="config-file">{{ $format === 'postman' ? 'Postman Collection v2.1 JSON file' : ($format === 'openapi' ? 'OpenAPI 3.0 JSON file' : 'MockDeck JSON file') }}</label>
                    <label class="file-dropzone {{ $configFile ? 'has-file' : '' }}" data-dropzone for="config-file">
                        <input class="sr-only" id="config-file" type="file" wire:model="configFile" accept=".json,application/json,application/vnd.mockdeck.config+json">
                        <span class="dropzone-icon" aria-hidden="true">⇧</span>
                        <strong>{{ $configFile ? 'File ready to validate' : 'Drop a JSON file here' }}</strong>
                        <span>{{ $configFile ? 'Choose another file if needed' : 'or browse from your device' }}</span>
                        <em>JSON only · maximum {{ number_format(config('mock.portable_config.max_bytes') / 1048576, 1) }} MB</em>
                    </label>
                    <div class="upload-progress" wire:loading.flex wire:target="configFile"><span class="spinner" aria-hidden="true"></span> Reading file…</div>
                    @if ($configFile)
                        <div class="selected-file">
                            <span aria-hidden="true">{ }</span>
                            <div><strong>{{ $configFile->getClientOriginalName() }}</strong><small>{{ number_format($configFile->getSize() / 1024, 1) }} KB</small></div>
                            <button class="icon-button" type="button" wire:click="removeFile" aria-label="Remove selected import file">Remove</button>
                        </div>
                    @endif
                    @error('configFile') <p class="field-error" data-error-for="{{ 'configFile' }}" role="alert">{{ $message }}</p> @enderror
                </div>

                @if ($format === 'postman')
                    <details class="normalized-details" data-disclosure>
                        <summary><x-disclosure-chevron />Also import a Postman Environment file</summary>
                        <div class="field">
                            <label for="postman-environment-file">Environment (optional)</label>
                            <label class="file-dropzone {{ $environmentFile ? 'has-file' : '' }}" data-dropzone for="postman-environment-file">
                                <input class="sr-only" id="postman-environment-file" type="file" wire:model="environmentFile" accept=".json,application/json">
                                <strong>{{ $environmentFile ? $environmentFile->getClientOriginalName() : 'Drop an Environment JSON file or browse' }}</strong>
                                <span>Its values override embedded collection/folder candidates.</span>
                            </label>
                            @error('environmentFile') <p class="field-error" data-error-for="{{ 'environmentFile' }}" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </details>
                @endif

                <fieldset class="field option-group import-modes" role="radiogroup" aria-labelledby="import-mode-legend">
                    <legend id="import-mode-legend">Import mode</legend>
                    @foreach ($modes as $importMode)
                        <label class="radio-option">
                            <x-radio name="import-mode" value="{{ $importMode->value }}" :checked="$mode === $importMode->value" wire:model.live="mode" />
                            <span>
                                <strong>{{ in_array($format, ['postman', 'openapi']) ? match ($importMode->value) { 'upsert' => 'Update matching', 'clone' => 'Clone', default => 'Create only' } : $importMode->label() }}</strong>
                                @if ($importMode->value === 'create-only')
                                    <x-badge variant="success">Safe default</x-badge>
                                    <small>{{ in_array($format, ['postman', 'openapi']) ? 'Skips operations with an existing correlation key.' : 'Stops without writing when an endpoint UUID already exists.' }}</small>
                                @elseif ($importMode->value === 'upsert')
                                    <x-badge variant="warning"><span aria-hidden="true">!</span> Overwrites matching endpoints &amp; responses</x-badge>
                                    <small>{{ $format === 'postman' ? 'Matches by folder, item name, method and path; replaces saved response pools.' : ($format === 'openapi' ? 'Matches by method and path correlation key; replaces saved response pools.' : 'Updates records that have the same portable UUID.') }}</small>
                                @else
                                    <small>Generates new UUIDs so imported records remain separate.</small>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </fieldset>

                @if ($mode === 'upsert' && $format === 'native')
                    <label class="confirmation-row">
                        <input type="checkbox" wire:model.live="replaceResponses">
                        <span><strong>Replace response pools</strong><br>Delete local responses omitted from updated endpoints.</span>
                    </label>
                @endif

                <span class="disabled-tooltip button-full" title="{{ ! $configFile ? 'Choose a valid JSON file before previewing the import.' : ($errors->has('configFile') ? 'Resolve the file validation error first.' : '') }}">
                    <button class="button button-secondary button-full" type="submit" wire:loading.attr="disabled" wire:target="preview" @disabled(! $configFile || $errors->has('configFile'))>
                        <span wire:loading.remove wire:target="preview,configFile">Preview import</span>
                        <span wire:loading wire:target="preview,configFile">Checking configuration…</span>
                    </button>
                </span>
            </form>
        </section>
    </div>

    <section class="card import-preview preview-reserved" aria-labelledby="preview-heading" aria-live="polite">
        <div class="section-heading">
            <div>
                <h2 id="preview-heading" tabindex="-1">Preview</h2>
                <p>Endpoint import and Environment variable creation each require confirmation.</p>
            </div>
        </div>

        @if ($plan === [])
            <div class="preview-empty">
                <span aria-hidden="true">i</span>
                <p><strong>No preview yet</strong> — choose a file and select Preview import.</p>
            </div>
        @else
            @php
                $changes = ($plan['counts']['creates'] ?? 0) + ($plan['counts']['updates'] ?? 0);
                $skipped = count(array_filter($plan['items'], fn ($item) => ($item['action'] ?? null) === 'skip'));
            @endphp
            @if (($plan['metadata']['format'] ?? '') === 'postman')
                <p><strong>{{ $plan['metadata']['title'] }}</strong> · {{ $plan['metadata']['request_count'] }} {{ Str::plural('request', $plan['metadata']['request_count']) }} · {{ $plan['metadata']['folder_count'] }} {{ Str::plural('folder', $plan['metadata']['folder_count']) }} · {{ $plan['metadata']['warning_count'] }} {{ Str::plural('warning', $plan['metadata']['warning_count']) }}</p>
                <div class="selection-preview" aria-label="Postman variable review">
                    @php($candidates = $plan['metadata']['variable_candidates'] ?? [])
                    @php($unknown = collect($candidates)->filter(fn ($candidate) => ! $candidate['known'] && ! ($candidate['exists_in_environment'] ?? false))->pluck('name')->all())
                    <strong>{{ count($candidates) }} {{ Str::plural('variable', count($candidates)) }} referenced, {{ count($unknown) }} without a known value</strong>
                    @if($unknown !== [])<p class="muted">{{ implode(', ', $unknown) }}</p>@endif
                    <div class="organization-grid">
                        <div class="field">
                            <label for="postman-variable-mode">Variable matching</label>
                            <select class="ui-select" id="postman-variable-mode" wire:model.live="variableMode">
                                <option value="exclude">Exclude from matching</option><option value="resolve">Resolve using Environment</option>
                            </select>
                            <p class="field-help">Exclude keeps the field out of matching. Resolve substitutes the selected Environment's current value into the signature at preview time and does not follow later changes.</p>
                        </div>
                        <div class="field">
                            <label for="postman-variable-environment">Environment for creation / resolution</label>
                            <select class="ui-select" id="postman-variable-environment" wire:model.live="variableEnvironmentId">
                                <option value="">Choose Environment</option>
                                @foreach($environments as $environment)<option value="{{ $environment->id }}">{{ $environment->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <p class="info-note">Request bodies remain literal.</p>
                    @if($candidates !== [])
                        <details class="normalized-details" data-disclosure wire:ignore.self wire:key="postman-variable-candidates" open>
                            <summary><x-disclosure-chevron />Review Environment variable candidates</summary>
                            <div class="table-scroll"><table class="log-table">
                                <thead><tr><th>Name</th><th>Candidate value</th><th>Source</th><th>Secret</th></tr></thead>
                                <tbody>@foreach($candidates as $candidate)
                                    <tr wire:key="postman-variable-{{ hash('sha256', $candidate['name']) }}">
                                        <td><code>{{ $candidate['name'] }}</code></td>
                                        <td>{{ ($candidate['exists_in_environment'] ?? false) ? 'Existing Environment value kept' : (! $candidate['known'] ? 'Empty placeholder' : ($candidate['is_secret'] ? '••••••••' : $candidate['value'])) }}</td>
                                        <td>{{ implode(', ', $candidate['sources']) }} @if($candidate['scope_conflict'])<x-badge variant="warning">Scoped values differ</x-badge>@endif</td>
                                        <td><label class="toggle-row"><span>Secret</span><input type="checkbox" wire:model="variableSecretChoices.{{ hash('sha256', $candidate['name']) }}" aria-label="Mark {{ $candidate['name'] }} as secret"></label></td>
                                    </tr>
                                @endforeach</tbody>
                            </table></div>
                            <button class="button button-primary button-small" type="button" wire:click="createEnvironmentVariables" data-confirm="Create the reviewed variables in the selected Environment? Existing variables will be kept." wire:loading.attr="disabled" wire:target="createEnvironmentVariables" @disabled($variableEnvironmentId === '')>Create these as Environment variables</button>
                            <small class="muted">Creates missing keys only. Existing values are kept; unknown candidates get an empty value.</small>
                        </details>
                    @endif
                    @error('variableEnvironmentId') <p class="field-error" data-error-for="{{ 'variableEnvironmentId' }}" role="alert">{{ $message }}</p> @enderror
                    @error('variables') <p class="field-error" data-error-for="{{ 'variables' }}" role="alert">{{ $message }}</p> @enderror
                </div>
                @if ($plan['metadata']['contains_secrets'] && ! $maskImportedSecrets)
                    <div class="secret-warning">
                        <span aria-hidden="true">!</span>
                        <div><strong>Possible credentials detected</strong><p>Mask tokens, API keys, cookies, and authentication values before sharing this configuration.</p></div>
                        <button class="button button-secondary button-small" type="button" wire:click="maskSecrets">Mask detected secrets</button>
                    </div>
                @elseif ($maskImportedSecrets)
                    <p class="info-note">Detected credentials are masked as REPLACE_ME in this import.</p>
                @endif
            @endif
            @if (($plan['metadata']['format'] ?? '') === 'openapi')
                <p><strong>{{ $plan['metadata']['title'] }}</strong> · {{ $plan['metadata']['request_count'] }} {{ Str::plural('operation', $plan['metadata']['request_count']) }} · {{ $plan['metadata']['folder_count'] }} {{ Str::plural('tag', $plan['metadata']['folder_count']) }} · {{ $plan['metadata']['warning_count'] }} {{ Str::plural('warning', $plan['metadata']['warning_count']) }}</p>
                @if (($plan['warnings'] ?? []) !== [])
                    <details class="normalized-details" data-disclosure wire:ignore.self wire:key="openapi-warnings" open>
                        <summary><x-disclosure-chevron />{{ count($plan['warnings']) }} {{ Str::plural('warning', count($plan['warnings'])) }} from OpenAPI document</summary>
                        <ul>@foreach ($plan['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
                    </details>
                @endif
            @endif
            <dl class="summary-grid import-summary-grid">
                <div><dt>New</dt><dd>{{ $plan['counts']['creates'] ?? 0 }}</dd></div>
                <div><dt>Updated</dt><dd>{{ $plan['counts']['updates'] ?? 0 }}</dd></div>
                <div><dt>Skipped</dt><dd>{{ $skipped }}</dd></div>
                <div><dt>Conflicts</dt><dd>{{ $plan['counts']['conflicts'] ?? 0 }}</dd></div>
                <div><dt>Invalid</dt><dd>{{ count($plan['errors'] ?? []) }}</dd></div>
            </dl>

            @if (($plan['counts']['revision_snapshots'] ?? 0) > 0)
                <div class="info-note revision-preview-note">
                    <strong>{{ $plan['counts']['revision_snapshots'] }} endpoints/responses will get a version snapshot before this update.</strong>
                    <p>These snapshots share one import batch, so every recorded update can be undone together.</p>
                </div>
            @endif

            @if ($plan['errors'] !== [])
                <div class="validation-panel error-panel" role="alert">
                    <strong>Resolve these errors before importing</strong>
                    <ul>@foreach ($plan['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
                    @if ($mode === 'create-only' && ($plan['counts']['conflicts'] ?? 0) > 0)
                        <button class="button button-secondary button-small" type="button" wire:click="switchToClone">Switch to Clone</button>
                    @endif
                </div>
            @endif

            @if ($plan['warnings'] !== [] && ($plan['metadata']['format'] ?? '') !== 'openapi')
                <div class="validation-panel warning-panel">
                    <strong>Review these warnings</strong>
                    <ul>@foreach ($plan['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
                </div>
            @endif

            @if ($plan['items'] !== [])
                <details class="import-items" data-disclosure open>
                    <summary><x-disclosure-chevron />Review {{ count($plan['items']) }} {{ Str::plural('item', count($plan['items'])) }}</summary>
                    <div class="table-scroll">
                        <table class="log-table import-table">
                            <thead><tr><th scope="col">Endpoint</th><th scope="col">Action</th><th scope="col">Signature</th><th scope="col">Reason</th></tr></thead>
                            <tbody>
                                @foreach ($plan['items'] as $item)
                                    <tr>
                                        <td><strong>{{ $item['name'] ?: ($item['method'] ?? 'Endpoint').' '.($item['path'] ?? '') }}</strong>@if (isset($item['collection']))
                                            <br><code>{{ $item['method'] }} {{ $item['path'] }}</code>
                                            <br><small>{{ $item['collection'] }} · {{ $item['response_count'] }} saved responses</small>
                                        @else<br><code>{{ $item['uuid'] }}</code>@endif</td>
                                        <td><x-badge :variant="$item['action'] === 'create' ? 'success' : ($item['action'] === 'update' ? 'info' : 'danger')">{{ ucfirst($item['action']) }}</x-badge></td>
                                        <td>{{ $item['variant'] ?? '—' }}</td>
                                        <td>{{ $item['message'] }}</td>
                                    </tr>
                                    @if(! empty($item['variable_fields']))
                                        <tr><td colspan="4"><details class="normalized-details" data-disclosure wire:ignore.self wire:key="postman-variable-fields-{{ $loop->index }}">
                                            <summary><x-disclosure-chevron />Variable fields · {{ count($item['variable_fields']) }}</summary>
                                            @foreach($item['variable_fields'] as $field)
                                                <div class="field">
                                                    <label for="variable-field-{{ $field['id'] }}">{{ ucfirst($field['field_type']) }} {{ $field['field_name'] }} · {{ implode(', ', $field['tokens']) }}</label>
                                                    <select class="ui-select ui-select-dense" id="variable-field-{{ $field['id'] }}" wire:model.live="variableFieldOverrides.{{ $field['id'] }}">
                                                        <option value="default">Import default ({{ $variableMode }})</option><option value="exclude">Exclude from matching</option><option value="resolve">Resolve using Environment</option>
                                                    </select>
                                                    @if($field['error'])<p class="field-error">{{ $field['error'] }}</p>@endif
                                                </div>
                                            @endforeach
                                        </details></td></tr>
                                    @endif
                                    @if (($item['warnings'] ?? []) !== [])
                                        <tr><td colspan="4">
                                            <details class="normalized-details" data-disclosure>
                                                <summary><x-disclosure-chevron />{{ count($item['warnings']) }} warnings for {{ $item['name'] }}</summary>
                                                <ul>@foreach ($item['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
                                            </details>
                                        </td></tr>
                                    @endif
                                    @if (($item['scripts'] ?? []) !== [])
                                        @foreach ($item['scripts'] as $scriptIndex => $script)
                                            <tr><td colspan="4">
                                                <details class="normalized-details" data-disclosure wire:ignore.self wire:key="postman-script-{{ $loop->parent->index }}-{{ $scriptIndex }}">
                                                    <summary><x-disclosure-chevron />{{ $script['type'] === 'prerequest' ? 'Pre-request' : 'Test' }} script · {{ $script['line_count'] }} {{ Str::plural('line', $script['line_count']) }}@if ($script['set_names'] !== []) · sets {{ implode(', ', $script['set_names']) }}@endif</summary>
                                                    <pre class="script-source">{{ $script['source'] }}</pre>
                                                </details>
                                            </td></tr>
                                        @endforeach
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @foreach ($plan['items'] as $item)
                                    @if ($item['action'] === 'update')
                    <details class="normalized-details revision-history-panel import-change-preview" data-disclosure wire:ignore.self wire:key="import-changes-{{ $loop->index }}">
                                            <summary><x-disclosure-chevron />Review changes for {{ $item['name'] }} · {{ count($item['changes'] ?? []) }} {{ Str::plural('field', count($item['changes'] ?? [])) }}</summary>
                                            <p class="field-help">{{ $item['response_pool_policy'] ?? '' }} Secret values are masked; long text is truncated.</p>
                                            @forelse ($item['changes'] ?? [] as $change)
                                                <article class="revision-diff-change">
                                                    <div class="revision-diff-heading"><code>{{ $change['path'] }}</code><x-badge>{{ $change['type'] }}</x-badge></div>
                                                    <div class="revision-diff-values">
                                                        @foreach (['before' => 'Before', 'after' => 'After'] as $side => $label)
                                                            <div><strong>{{ $label }}</strong><pre>{{ is_array($change[$side]) || is_object($change[$side]) ? json_encode($change[$side], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : (is_bool($change[$side]) ? ($change[$side] ? 'true' : 'false') : ($change[$side] ?? '—')) }}</pre></div>
                                                        @endforeach
                                                    </div>
                                                </article>
                                            @empty
                                                <p>No endpoint or response field changes. Import trace metadata may be refreshed.</p>
                                            @endforelse
                                        </details>
                                    @endif
                    @endforeach
                </details>
            @endif

            @if ($format === 'native' && $plan['warnings'] !== [] && $plan['can_apply'])
                <label class="confirmation-row preview-confirmation">
                    <input type="checkbox" wire:model.live="acknowledgeWarnings">
                    <span>I reviewed the warnings and want to continue.</span>
                </label>
            @endif

            @error('import') <p class="field-error" data-error-for="{{ 'import' }}" role="alert">{{ $message }}</p> @enderror

            <div class="form-actions preview-actions">
                <button class="text-button" type="button" wire:click="exportAll">Export current scope before importing</button>
                <p class="field-help">Uses the export scope and redaction settings above; this may be a partial, redacted copy.</p>
                <span class="disabled-tooltip" title="{{ ! $plan['can_apply'] ? 'Resolve preview errors before importing.' : (($format === 'native' && $plan['warnings'] !== [] && ! $acknowledgeWarnings) ? 'Review and acknowledge the warnings first.' : '') }}">
                    <button
                        class="button button-primary"
                        type="button"
                        wire:click="apply"
                        wire:loading.attr="disabled"
                        wire:target="apply"
                        @disabled(! $plan['can_apply'] || ($format === 'native' && $plan['warnings'] !== [] && ! $acknowledgeWarnings))
                    >
                        <span wire:loading.remove wire:target="apply">Confirm import ({{ $changes }} {{ Str::plural('change', $changes) }})</span>
                        <span wire:loading wire:target="apply">Importing atomically…</span>
                    </button>
                </span>
            </div>
        @endif
    </section>

    @if ($summary !== [])
        <section class="card import-success" aria-live="polite">
            <span class="success-mark" aria-hidden="true">✓</span>
            <div>
                <h2>Import applied atomically</h2>
                <p>{{ $summary['endpoints_created'] }} endpoints created, {{ $summary['endpoints_updated'] }} updated, {{ $summary['responses_created'] }} responses created, and {{ $summary['responses_updated'] }} updated.</p>
                @if (($summary['revision_snapshots'] ?? 0) > 0)
                    @php($createdEndpoints = $importedEndpoints->whereNotIn('uuid', $importedUpdatedEndpointUuids))
                    @php($undoScope = 'Undo restores changed existing endpoints and responses to their pre-import state, including responses removed by authoritative replacement. Newly created endpoints and separately created Environment variables are retained. Runtime counters are untouched.')
                    @php($undoEndpointCount = $undoItems->where('type', 'endpoint')->count())
                    @php($undoResponseCount = $undoItems->where('type', 'response')->count())
                    @php($restoreMessage = 'Restore '.$undoEndpointCount.' '.Str::plural('endpoint', $undoEndpointCount).' and '.$undoResponseCount.' '.Str::plural('response', $undoResponseCount).' from '.$summary['revision_snapshots'].' recorded import '.Str::plural('snapshot', $summary['revision_snapshots']).': '.$undoItems->pluck('label')->implode(', ').'.')
                    @php($retainMessage = 'Retain '.$summary['endpoints_created'].' newly created '.Str::plural('endpoint', $summary['endpoints_created']).($createdEndpoints->isNotEmpty() ? ': '.$createdEndpoints->map->displayName()->implode(', ') : '').'.')
                    <p class="field-help" data-import-undo-scope>{{ $undoScope }}</p>
                    <dl class="definition-list" data-import-undo-summary>
                        <div><dt>Restores</dt><dd>{{ $restoreMessage }}</dd></div>
                        <div><dt>Retains</dt><dd>{{ $retainMessage }} Separately created Environment variables are retained.</dd></div>
                    </dl>
                    <p class="import-undo-line">
                        <strong>{{ $summary['revision_snapshots'] }} {{ Str::plural('change', $summary['revision_snapshots']) }} made</strong>
                        @if ($importUndone)
                            <x-badge variant="success">Import undone</x-badge>
                        @else
                            <button
                                class="text-button"
                                type="button"
                                wire:click="undoImport"
                                data-confirm-title="Undo import" data-confirm-danger="true" data-confirm="{{ $restoreMessage }} {{ $retainMessage }} {{ $undoScope }} A new rollback revision will be kept for every restored item."
                            >Undo this import</button>
                        @endif
                    </p>
                @endif
                @if ($importedEndpoints->isNotEmpty())
                    <div class="imported-links">
                        @foreach ($importedEndpoints as $importedEndpoint)
                            <a href="{{ route('dashboard.endpoints.edit', $importedEndpoint) }}" wire:navigate>{{ $importedEndpoint->displayName() }} →</a>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif
</div>
