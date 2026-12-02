import { loadVeratagAdminConfig } from '../config/loadVeratagAdminConfig'

/** Mirrors the backend's ChannelVisitorDisclosureLanguageModeKey unique_name values exactly. */
export type ChannelVisitorDisclosureLanguageMode = 'visitor_preferred' | 'server_preferred'

/** Mirrors the backend's LanguageKey enum's bcp47 values exactly. */
export type SupportedDisclosureLanguage =
  | 'bg'
  | 'hr'
  | 'cs'
  | 'da'
  | 'nl'
  | 'en'
  | 'et'
  | 'fi'
  | 'fr'
  | 'de'
  | 'el'
  | 'hu'
  | 'ga'
  | 'it'
  | 'lv'
  | 'lt'
  | 'mt'
  | 'pl'
  | 'pt'
  | 'ro'
  | 'sk'
  | 'sl'
  | 'es'
  | 'sv'

export const SUPPORTED_DISCLOSURE_LANGUAGES: readonly SupportedDisclosureLanguage[] = [
  'bg',
  'hr',
  'cs',
  'da',
  'nl',
  'en',
  'et',
  'fi',
  'fr',
  'de',
  'el',
  'hu',
  'ga',
  'it',
  'lv',
  'lt',
  'mt',
  'pl',
  'pt',
  'ro',
  'sk',
  'sl',
  'es',
  'sv',
]

/**
 * The backend-ground-truth visitor disclosure language settings for this
 * channel, synced via /pull-synchronization. `hasBeenSynced` is false only before
 * the very first successful sync has ever populated these — the admin UI
 * must not show the editable section until this is true, since there is no
 * meaningful local default to show or edit before then.
 */
export type ChannelVisitorDisclosureLanguageSettings = {
  preferredMode: ChannelVisitorDisclosureLanguageMode | ''
  fallbackLanguageBcp47: SupportedDisclosureLanguage | ''
  hasBeenSynced: boolean
}

type SettingsResponse = {
  apiKey: string
  channelDashboardUrl: string
  channelDisplayName: string
  channelVisitorDisclosureLanguageSettings: ChannelVisitorDisclosureLanguageSettings
  compatibility: CompatibilityStatus
  hasConnectedSuccessfullyAtLeastOnce: boolean
  /** Setup checklist from hosts that need one-time setup; absent on hosts that do not. */
  hostSetup?: HostSetupStatus
  lastPullSynchronizationStatus: PullSynchronizationAttemptStatus
  veratagDashboardBaseUrl: string
}

/** Whether this package's own release is still accepted by the backend — see CompatibilityCheckApiService. */
export type CompatibilityStatus = {
  status: 'ok' | 'update_required' | 'disabled'
  message: string | null
}


type VerificationFileState = { exists: boolean; token: string; url: string }

export type HostSetupCheck = {
  id: string
  label: string
  state: 'ok' | 'warning' | 'action_required'
  detail: string
}

/** Host-provided setup checklist. The host words every string; the UI only renders them. */
export type HostSetupStatus = {
  title: string
  checks: HostSetupCheck[]
  actionLabel: string
  actionRequired: boolean
}

type PullSynchronizationAttemptStatus = {
  httpResponseCode: number
  httpStatusText: string
  message: string
  ok: boolean
  receivedDisclosureEntryCount: number | null
  statusSource: 'local-integration' | 'remote-backend-response' | 'remote-http-protocol'
  updated_at: string
}

const EMPTY_PULL_SYNCHRONIZATION_STATUS: PullSynchronizationAttemptStatus = {
  httpResponseCode: 0,
  httpStatusText: '',
  message: '',
  ok: false,
  receivedDisclosureEntryCount: null,
  statusSource: 'local-integration',
  updated_at: '',
}

type PullSynchronizationStatusResponse = {
  entryCount: number | null
  lastPullSynchronizationStatus: PullSynchronizationAttemptStatus
  nextPullSynchronizationAt: string | null
  storedContentCount: number
  storedContentSynchronizedAt: string | null
}

type PullSynchronizationRunResponse = PullSynchronizationStatusResponse & {
  batchId: number | null
  message: string
  ok: boolean
}

type SettingsUpdatePayload = {
  apiKey?: string
}

type RawRenderScriptStatus = {
  fileName: string
  requiredVersion: string
  cachedVersion: string | null
  lastFetchOk: boolean
  lastFetchErrorMessage: string | null
  lastFetchAt: string | null
}

type RenderScriptSyncStatusResponse = {
  ok: boolean
  message: string
  statuses: RawRenderScriptStatus[]
}

type RawIssue = {
  id: number | null
  reason: string
  impact: string
  message: string
  detectedAt: string | null
}

type RawEmbeddedPushApiStatus = {
  configured: boolean
  enabled: boolean
  hasSecret: boolean
  secretStub: string | null
  lastPushAttemptAt: string | null
  lastPushAttemptStatus: string | null
  lastPushAttemptStatusMessage: string | null
  lastSuccessfulPushAt: string | null
  lastSuccessfulPushMessage: string | null
}

type RawConfigurationEntry = {
  name: string
  issues: RawIssue[]
  placementRefs: string[]
  slots: Record<string, Record<string, { templateRef: string } | { custom: string }>>
}

type RawPlacementEntry = {
  name: string
  issues: RawIssue[]
  schema: { schemaName: string; schemaVersion: string }
  renderScript: { fileName: string; scriptReleaseVersion: string }
  rawParams: unknown
  slotBindings: Record<string, string>
}

type RawTextTemplateEntry = {
  name: string
  issues: RawIssue[]
  texts: Record<string, string>
}

type RawContentItem = {
  contentId: string
  contentType: string
  contentHtmlTag: string
  contentDisplay: unknown
  disclosureType: string | null
  configurationRef: string | null
  shouldBeDisclosed: boolean | null
  issues: RawIssue[]
}

type RawPage = { pageUrl: string; content: RawContentItem[] }

export type ContentOverviewIssue = RawIssue

export type ContentOverviewItem = {
  id: string
  pageUrl: string
  contentType: string
  contentHtmlTag: string
  contentDisplay: unknown
  disclosureType: string | null
  configurationRef: string | null
  configurationName: string | null
  isDisclosed: boolean | null
  issues: ContentOverviewIssue[]
}

export type ContentOverviewPage = {
  content: ContentOverviewItem[]
  totalPages: number
  totalElements: number
  pageNumber: number
  pageSize: number
  first: boolean
  last: boolean
  numberOfElements: number
  empty: boolean
}

export type ContentOverviewPageUrlOption = { pageUrl: string; contentCount: number }

export type ContentOverviewSortField =
  | 'ADDED_ORDER'
  | 'CONTENT_TYPE'
  | 'DISCLOSURE_TYPE'
  | 'PAGE_URL'
export type ContentOverviewSortDirection = 'asc' | 'desc'

export type ContentOverviewQuery = {
  searchText: string
  contentTypes: readonly string[]
  disclosureTypes: readonly string[]
  pageUrls: readonly string[]
  isDisclosed: boolean | null
  issueImpacts: readonly string[]
  sortBy: ContentOverviewSortField | null
  sortDir: ContentOverviewSortDirection
  pageNumber: number
  pageSize: number
}

/** Mirrors the backend's CmsPluginChannelPathsDto — every value is a path relative to veratagDashboardBaseUrl. */
type RawChannelPaths = {
  channelDashboardPath: string
  channelDisclosureConfigurationsPath: string
  channelDisclosureTextTemplatesPath: string
  channelDisclosurePlacementsPath: string
  channelContentManagementPath: string
  channelSettingsPath: string
}

type RawDisclosuresResponse = {
  channelDetails: {
    displayName: string | null
    paths: RawChannelPaths
    pushApiStatus: RawEmbeddedPushApiStatus | null
  }
  configurations: Record<string, RawConfigurationEntry>
  placements: Record<string, RawPlacementEntry>
  textTemplates: Record<string, RawTextTemplateEntry>
  pages: RawPage[]
}

type PushApiStatus = {
  configured: boolean
  enabled: boolean
  endpointUrl: string | null
  hasCredential: boolean
  secretStub: string | null
  lastPushAttemptAt: string | null
  lastPushAttemptStatus: 'SUCCESS' | 'FAILURE' | null
  lastPushAttemptStatusMessage: string | null
  lastSuccessfulPushAt: string | null
  lastSuccessfulPushMessage: string | null
  /** The real, fixed public push route pushes are received at (see PushApiReceivingRouteRegistrar) — always present, independent of `configured`/`endpointUrl`. */
  receivingUrl: string
}

type PushReceivedLogEntry = {
  id: number
  receivedAt: string
  instruction: string
  ref: string | null
  appliedSuccessfully: boolean
  errorMessage: string | null
}

export type PushReceivedLogPage = {
  content: PushReceivedLogEntry[]
  totalPages: number
  totalElements: number
  pageNumber: number
  pageSize: number
  first: boolean
  last: boolean
  numberOfElements: number
  empty: boolean
}

const EMPTY_PUSH_API_STATUS: PushApiStatus = {
  configured: false,
  enabled: false,
  endpointUrl: null,
  hasCredential: false,
  secretStub: null,
  lastPushAttemptAt: null,
  lastPushAttemptStatus: null,
  lastPushAttemptStatusMessage: null,
  lastSuccessfulPushAt: null,
  lastSuccessfulPushMessage: null,
  receivingUrl: '',
}

function dispatchSettingsUpdatedEvent(settings: SettingsResponse): void {
  window.dispatchEvent(
    new CustomEvent<SettingsResponse>('veratag:settings-updated', { detail: settings }),
  )
}

async function requestAdminUiBridge<TResponse>(
  path: string,
  init: RequestInit | undefined,
  decode: (data: unknown) => TResponse,
): Promise<TResponse> {
  const config = loadVeratagAdminConfig()
  const headers = new Headers(init?.headers)
  headers.set('Accept', 'application/json')
  headers.set(config.adminAuthHeaderName, config.adminAuthToken)
  if (init?.body !== undefined) headers.set('Content-Type', 'application/json')
  const response = await fetch(`${config.restApiBaseUrl}${path}`, {
    ...init,
    credentials: 'same-origin',
    headers,
  })
  let raw: unknown
  try {
    raw = await response.json()
  } catch {
    throw new Error(
      `The vera[tag] API returned an invalid JSON response (HTTP ${response.status}).`,
    )
  }
  if (!response.ok) {
    const error = objectValue(raw, 'API error')
    throw new Error(textValue(error.message, 'API error message'))
  }
  return decode(raw)
}

export async function loadAdminSettings(): Promise<SettingsResponse> {
  const response = await requestAdminUiBridge<SettingsResponse>(
    'settings',
    { method: 'GET' },
    decodeSettings,
  )
  dispatchSettingsUpdatedEvent(response)
  return response
}

export async function updateAdminSettings(
  payload: SettingsUpdatePayload,
): Promise<SettingsResponse> {
  const response = await requestAdminUiBridge<SettingsResponse>(
    'settings',
    {
      body: JSON.stringify(payload),
      method: 'POST',
    },
    decodeSettings,
  )
  dispatchSettingsUpdatedEvent(response)
  return response
}

export async function updateVisitorDisclosureLanguageSettings(
  preferredMode: ChannelVisitorDisclosureLanguageMode,
  fallbackLanguageBcp47: SupportedDisclosureLanguage,
): Promise<ChannelVisitorDisclosureLanguageSettings> {
  return requestAdminUiBridge(
    'visitor-disclosure-language-settings',
    {
      body: JSON.stringify({ preferredMode, fallbackLanguageBcp47 }),
      method: 'PUT',
    },
    decodeVisitorSettings,
  )
}

/** Runs the host's one-click setup action and returns the refreshed checklist. */
export async function runHostSetup(): Promise<HostSetupStatus> {
  return requestAdminUiBridge(
    'host-setup',
    { body: JSON.stringify({}), method: 'POST' },
    decodeHostSetup,
  )
}

export async function loadVerificationFile(): Promise<{ verificationFile: VerificationFileState }> {
  return requestAdminUiBridge('verification-file', { method: 'GET' }, decodeVerification)
}
export async function configureVerificationFile(
  verificationFileToken: string,
): Promise<{ verificationFile: VerificationFileState }> {
  return requestAdminUiBridge(
    'verification-file',
    {
      body: JSON.stringify({ verificationFileToken }),
      method: 'POST',
    },
    decodeVerification,
  )
}
export async function removeVerificationFile(): Promise<{
  verificationFile: VerificationFileState
}> {
  return requestAdminUiBridge('verification-file', { method: 'DELETE' }, decodeVerification)
}

export async function runPullSynchronization(): Promise<PullSynchronizationRunResponse> {
  return requestAdminUiBridge(
    'pull-synchronization/run',
    {
      body: JSON.stringify({}),
      method: 'POST',
    },
    decodePullRun,
  )
}
export async function loadPullSynchronizationStatus(): Promise<PullSynchronizationStatusResponse> {
  return requestAdminUiBridge('pull-synchronization/status', { method: 'GET' }, decodePullStatus)
}
export async function loadRawDisclosures(): Promise<RawDisclosuresResponse> {
  return requestAdminUiBridge('raw-disclosures', { method: 'GET' }, decodeRawDisclosures)
}

function buildContentOverviewQueryString(query: ContentOverviewQuery): string {
  const params = new URLSearchParams()
  if (query.searchText.trim() !== '') params.set('searchText', query.searchText.trim())
  for (const contentType of query.contentTypes) params.append('contentType[]', contentType)
  for (const disclosureType of query.disclosureTypes)
    params.append('disclosureType[]', disclosureType)
  for (const pageUrl of query.pageUrls) params.append('pageUrl[]', pageUrl)
  if (query.isDisclosed !== null) params.set('isDisclosed', String(query.isDisclosed))
  for (const issueImpact of query.issueImpacts) params.append('issueImpact[]', issueImpact)
  if (query.sortBy !== null) {
    params.set('sortBy', query.sortBy)
    params.set('sortDir', query.sortDir)
  }
  params.set('pageNumber', String(query.pageNumber))
  params.set('pageSize', String(query.pageSize))
  return params.toString()
}

export async function loadContentOverviewPage(
  query: ContentOverviewQuery,
): Promise<ContentOverviewPage> {
  return requestAdminUiBridge(
    `content-overview?${buildContentOverviewQueryString(query)}`,
    {
      method: 'GET',
    },
    decodeContentOverview,
  )
}

export async function loadContentOverviewPageUrls(): Promise<{
  pageUrls: ContentOverviewPageUrlOption[]
}> {
  return requestAdminUiBridge('content-overview/page-urls', { method: 'GET' }, decodePageUrls)
}

export async function loadRenderScriptSyncStatus(): Promise<RenderScriptSyncStatusResponse> {
  return requestAdminUiBridge('render-script-sync/status', { method: 'GET' }, decodeRenderStatus)
}
export async function runRenderScriptSync(): Promise<RenderScriptSyncStatusResponse> {
  return requestAdminUiBridge(
    'render-script-sync/pull',
    {
      body: JSON.stringify({}),
      method: 'POST',
    },
    decodeRenderStatus,
  )
}

export async function loadPushApiStatus(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', { method: 'GET' }, decodePushStatus)
}
export async function configurePushApi(): Promise<PushApiStatus> {
  return requestAdminUiBridge(
    'push-api',
    { body: JSON.stringify({}), method: 'PUT' },
    decodePushStatus,
  )
}
export async function setPushApiEnabled(enabled: boolean): Promise<PushApiStatus> {
  return requestAdminUiBridge(
    'push-api/enabled',
    {
      body: JSON.stringify({ enabled }),
      method: 'PATCH',
    },
    decodePushStatus,
  )
}
export async function removePushApi(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', { method: 'DELETE' }, decodePushStatus)
}

export type UnregisterFromChannelResult = {
  ok: boolean
  backendRemovalWarning: string | null
}

/**
 * Tells the backend to remove this channel's push API configuration, then
 * resets this package's own local state back to exactly how it was on a
 * fresh install — same local reset an authenticated CHANNEL_DELETE push
 * from the backend would trigger. After this resolves, every other
 * settings/status value this admin UI holds is stale and the page should
 * reload or re-fetch everything from scratch.
 */
export async function unregisterFromChannel(): Promise<UnregisterFromChannelResult> {
  return requestAdminUiBridge(
    'unregister-from-channel',
    {
      body: JSON.stringify({}),
      method: 'POST',
    },
    decodeReset,
  )
}
export async function loadPushReceivedLogPage(
  pageNumber: number,
  pageSize: number,
): Promise<PushReceivedLogPage> {
  return requestAdminUiBridge(
    `push-api/recent?pageNumber=${encodeURIComponent(String(pageNumber))}&pageSize=${encodeURIComponent(String(pageSize))}`,
    { method: 'GET' },
    decodePushLog,
  )
}
export async function loadPushReceivedLog(limit = 50): Promise<PushReceivedLogEntry[]> {
  const page = await loadPushReceivedLogPage(1, limit)
  return page.content
}

export { EMPTY_PUSH_API_STATUS, EMPTY_PULL_SYNCHRONIZATION_STATUS }
export type {
  PullSynchronizationStatusResponse,
  PushApiStatus,
  PushReceivedLogEntry,
  RawChannelPaths,
  RawConfigurationEntry,
  RawContentItem,
  RawDisclosuresResponse,
  RawEmbeddedPushApiStatus,
  RawIssue,
  RawPage,
  RawPlacementEntry,
  RawRenderScriptStatus,
  RawTextTemplateEntry,
  RenderScriptSyncStatusResponse,
  SettingsResponse,
  PullSynchronizationRunResponse,
  PullSynchronizationAttemptStatus,
  VerificationFileState,
}

function badResponse(field: string): never {
  throw new Error(`The vera[tag] API returned invalid ${field}.`)
}

function objectValue(input: unknown, field: string): Record<string, unknown> {
  if (input === null || typeof input !== 'object' || Array.isArray(input)) {
    return badResponse(field)
  }
  return Object.fromEntries(Object.entries(input))
}

function textValue(value: unknown, field: string): string {
  return typeof value === 'string' ? value : badResponse(field)
}

function numberValue(value: unknown, field: string): number {
  return typeof value === 'number' && Number.isFinite(value) ? value : badResponse(field)
}

function booleanValue(value: unknown, field: string): boolean {
  return typeof value === 'boolean' ? value : badResponse(field)
}

function nullableText(value: unknown, field: string): string | null {
  return value === null ? null : textValue(value, field)
}

function nullableNumber(value: unknown, field: string): number | null {
  return value === null ? null : numberValue(value, field)
}

function stringList(value: unknown, field: string): string[] {
  if (!Array.isArray(value)) return badResponse(field)
  return value.map((item) => textValue(item, field))
}

function typedList<T>(value: unknown, field: string, parse: (value: unknown) => T): T[] {
  if (!Array.isArray(value)) return badResponse(field)
  return value.map(parse)
}

function stringMap(value: unknown, field: string): Record<string, string> {
  const output: Record<string, string> = {}
  for (const [key, entry] of Object.entries(objectValue(value, field))) {
    output[key] = textValue(entry, `${field}.${key}`)
  }
  return output
}

function typedMap<T>(
  value: unknown,
  field: string,
  parse: (entry: unknown) => T,
): Record<string, T> {
  const output: Record<string, T> = {}
  for (const [key, entry] of Object.entries(objectValue(value, field))) {
    output[key] = parse(entry)
  }
  return output
}

function languageValue(value: unknown): SupportedDisclosureLanguage {
  for (const candidate of SUPPORTED_DISCLOSURE_LANGUAGES) {
    if (value === candidate) return candidate
  }
  return badResponse('language')
}

function preferredModeValue(value: unknown): ChannelVisitorDisclosureLanguageMode {
  if (value === 'visitor_preferred' || value === 'server_preferred') return value
  return badResponse('preferred language mode')
}

function disclosureLanguageSettings(value: unknown): ChannelVisitorDisclosureLanguageSettings {
  const item = objectValue(value, 'channelVisitorDisclosureLanguageSettings')
  const synced = booleanValue(item.hasBeenSynced, 'hasBeenSynced')
  return {
    preferredMode:
      item.preferredMode === '' && !synced ? '' : preferredModeValue(item.preferredMode),
    fallbackLanguageBcp47:
      item.fallbackLanguageBcp47 === '' && !synced ? '' : languageValue(item.fallbackLanguageBcp47),
    hasBeenSynced: synced,
  }
}

function compatibilityValue(value: unknown): CompatibilityStatus {
  const item = objectValue(value, 'compatibility')
  const status = item.status
  if (status !== 'ok' && status !== 'update_required' && status !== 'disabled') {
    return badResponse('compatibility.status')
  }
  return { status, message: nullableText(item.message, 'compatibility.message') }
}

function pullAttempt(value: unknown): PullSynchronizationAttemptStatus {
  const item = objectValue(value, 'lastPullSynchronizationStatus')
  const source = item.statusSource
  if (
    source !== 'local-integration' &&
    source !== 'remote-backend-response' &&
    source !== 'remote-http-protocol'
  ) {
    return badResponse('lastPullSynchronizationStatus.statusSource')
  }
  return {
    httpResponseCode: numberValue(item.httpResponseCode, 'httpResponseCode'),
    httpStatusText: textValue(item.httpStatusText, 'httpStatusText'),
    message: textValue(item.message, 'message'),
    ok: booleanValue(item.ok, 'ok'),
    receivedDisclosureEntryCount: nullableNumber(
      item.receivedDisclosureEntryCount,
      'receivedDisclosureEntryCount',
    ),
    statusSource: source,
    updated_at: textValue(item.updated_at, 'updated_at'),
  }
}

function setupCheck(value: unknown): HostSetupCheck {
  const item = objectValue(value, 'hostSetup.check')
  const state = item.state
  if (state !== 'ok' && state !== 'warning' && state !== 'action_required')
    return badResponse('hostSetup.check.state')
  return {
    id: textValue(item.id, 'hostSetup.check.id'),
    label: textValue(item.label, 'hostSetup.check.label'),
    state,
    detail: textValue(item.detail, 'hostSetup.check.detail'),
  }
}

function decodeHostSetup(value: unknown): HostSetupStatus {
  const item = objectValue(value, 'hostSetup')
  return {
    title: textValue(item.title, 'hostSetup.title'),
    checks: typedList(item.checks, 'hostSetup.checks', setupCheck),
    actionLabel: textValue(item.actionLabel, 'hostSetup.actionLabel'),
    actionRequired: booleanValue(item.actionRequired, 'hostSetup.actionRequired'),
  }
}

function decodeSettings(value: unknown): SettingsResponse {
  const item = objectValue(value, 'settings')
  return {
    apiKey: textValue(item.apiKey, 'settings.apiKey'),
    channelDashboardUrl: textValue(item.channelDashboardUrl, 'settings.channelDashboardUrl'),
    channelDisplayName: textValue(item.channelDisplayName, 'settings.channelDisplayName'),
    channelVisitorDisclosureLanguageSettings: disclosureLanguageSettings(
      item.channelVisitorDisclosureLanguageSettings,
    ),
    compatibility: compatibilityValue(item.compatibility),
    hasConnectedSuccessfullyAtLeastOnce: booleanValue(
      item.hasConnectedSuccessfullyAtLeastOnce,
      'settings.hasConnectedSuccessfullyAtLeastOnce',
    ),
    ...(item.hostSetup === undefined ? {} : { hostSetup: decodeHostSetup(item.hostSetup) }),
    lastPullSynchronizationStatus: pullAttempt(item.lastPullSynchronizationStatus),
    veratagDashboardBaseUrl: textValue(
      item.veratagDashboardBaseUrl,
      'settings.veratagDashboardBaseUrl',
    ),
  }
}


function decodeVisitorSettings(value: unknown): ChannelVisitorDisclosureLanguageSettings {
  return disclosureLanguageSettings(value)
}

function decodeVerification(value: unknown): { verificationFile: VerificationFileState } {
  const response = objectValue(value, 'verification-file')
  const item = objectValue(response.verificationFile, 'verificationFile')
  return {
    verificationFile: {
      exists: booleanValue(item.exists, 'verificationFile.exists'),
      token: textValue(item.token, 'verificationFile.token'),
      url: textValue(item.url, 'verificationFile.url'),
    },
  }
}

function decodePullStatus(value: unknown): PullSynchronizationStatusResponse {
  const item = objectValue(value, 'pull synchronization')
  return {
    entryCount: nullableNumber(item.entryCount, 'entryCount'),
    lastPullSynchronizationStatus: pullAttempt(item.lastPullSynchronizationStatus),
    nextPullSynchronizationAt: nullableText(
      item.nextPullSynchronizationAt,
      'nextPullSynchronizationAt',
    ),
    storedContentCount: numberValue(item.storedContentCount, 'storedContentCount'),
    storedContentSynchronizedAt: nullableText(
      item.storedContentSynchronizedAt,
      'storedContentSynchronizedAt',
    ),
  }
}

function decodePullRun(value: unknown): PullSynchronizationRunResponse {
  const item = objectValue(value, 'pull run')
  return {
    ...decodePullStatus(value),
    batchId: nullableNumber(item.batchId, 'batchId'),
    message: textValue(item.message, 'message'),
    ok: booleanValue(item.ok, 'ok'),
  }
}

function decodeIssue(value: unknown): RawIssue {
  const item = objectValue(value, 'issue')
  return {
    id: nullableNumber(item.id, 'issue.id'),
    reason: textValue(item.reason, 'issue.reason'),
    impact: textValue(item.impact, 'issue.impact'),
    message: textValue(item.message, 'issue.message'),
    detectedAt: nullableText(item.detectedAt, 'issue.detectedAt'),
  }
}

function decodeChannelPaths(value: unknown): RawChannelPaths {
  const item = objectValue(value, 'channelDetails.paths')
  return {
    channelDashboardPath: textValue(item.channelDashboardPath, 'channelDashboardPath'),
    channelDisclosureConfigurationsPath: textValue(
      item.channelDisclosureConfigurationsPath,
      'channelDisclosureConfigurationsPath',
    ),
    channelDisclosureTextTemplatesPath: textValue(
      item.channelDisclosureTextTemplatesPath,
      'channelDisclosureTextTemplatesPath',
    ),
    channelDisclosurePlacementsPath: textValue(
      item.channelDisclosurePlacementsPath,
      'channelDisclosurePlacementsPath',
    ),
    channelContentManagementPath: textValue(
      item.channelContentManagementPath,
      'channelContentManagementPath',
    ),
    channelSettingsPath: textValue(item.channelSettingsPath, 'channelSettingsPath'),
  }
}

function decodeEmbeddedPush(value: unknown): RawEmbeddedPushApiStatus {
  const item = objectValue(value, 'channelDetails.pushApiStatus')
  return {
    configured: booleanValue(item.configured, 'configured'),
    enabled: booleanValue(item.enabled, 'enabled'),
    hasSecret: booleanValue(item.hasSecret, 'hasSecret'),
    secretStub: nullableText(item.secretStub, 'secretStub'),
    lastPushAttemptAt: nullableText(item.lastPushAttemptAt, 'lastPushAttemptAt'),
    lastPushAttemptStatus: nullableText(item.lastPushAttemptStatus, 'lastPushAttemptStatus'),
    lastPushAttemptStatusMessage: nullableText(
      item.lastPushAttemptStatusMessage,
      'lastPushAttemptStatusMessage',
    ),
    lastSuccessfulPushAt: nullableText(item.lastSuccessfulPushAt, 'lastSuccessfulPushAt'),
    lastSuccessfulPushMessage: nullableText(
      item.lastSuccessfulPushMessage,
      'lastSuccessfulPushMessage',
    ),
  }
}

function decodeSlotEntry(value: unknown): { templateRef: string } | { custom: string } {
  const item = objectValue(value, 'disclosure slot')
  if (typeof item.templateRef === 'string') return { templateRef: item.templateRef }
  if (typeof item.custom === 'string') return { custom: item.custom }
  return badResponse('disclosure slot value')
}

function decodeConfiguration(value: unknown): RawConfigurationEntry {
  const item = objectValue(value, 'configuration')
  return {
    name: textValue(item.name, 'configuration.name'),
    issues: typedList(item.issues, 'configuration.issues', decodeIssue),
    placementRefs: stringList(item.placementRefs, 'configuration.placementRefs'),
    slots: typedMap(item.slots, 'configuration.slots', (slot) =>
      typedMap(slot, 'slot languages', decodeSlotEntry),
    ),
  }
}

function decodePlacement(value: unknown): RawPlacementEntry {
  const item = objectValue(value, 'placement')
  const schema = objectValue(item.schema, 'placement.schema')
  const script = objectValue(item.renderScript, 'placement.renderScript')
  return {
    name: textValue(item.name, 'placement.name'),
    issues: typedList(item.issues, 'placement.issues', decodeIssue),
    schema: {
      schemaName: textValue(schema.schemaName, 'schemaName'),
      schemaVersion: textValue(schema.schemaVersion, 'schemaVersion'),
    },
    renderScript: {
      fileName: textValue(script.fileName, 'fileName'),
      scriptReleaseVersion: textValue(script.scriptReleaseVersion, 'scriptReleaseVersion'),
    },
    rawParams: item.rawParams,
    slotBindings: stringMap(item.slotBindings, 'placement.slotBindings'),
  }
}

function decodeTextTemplate(value: unknown): RawTextTemplateEntry {
  const item = objectValue(value, 'textTemplate')
  return {
    name: textValue(item.name, 'textTemplate.name'),
    issues: typedList(item.issues, 'textTemplate.issues', decodeIssue),
    texts: stringMap(item.texts, 'textTemplate.texts'),
  }
}

function decodeContentItem(value: unknown): RawContentItem {
  const item = objectValue(value, 'content item')
  return {
    contentId: textValue(item.contentId, 'contentId'),
    contentType: textValue(item.contentType, 'contentType'),
    contentHtmlTag: textValue(item.contentHtmlTag, 'contentHtmlTag'),
    contentDisplay: item.contentDisplay,
    disclosureType: nullableText(item.disclosureType, 'disclosureType'),
    configurationRef: nullableText(item.configurationRef, 'configurationRef'),
    shouldBeDisclosed:
      item.shouldBeDisclosed === null
        ? null
        : booleanValue(item.shouldBeDisclosed, 'shouldBeDisclosed'),
    issues: typedList(item.issues, 'issues', decodeIssue),
  }
}

function decodePage(value: unknown): RawPage {
  const item = objectValue(value, 'page')
  return {
    pageUrl: textValue(item.pageUrl, 'pageUrl'),
    content: typedList(item.content, 'page.content', decodeContentItem),
  }
}

function decodeRawDisclosures(value: unknown): RawDisclosuresResponse {
  const item = objectValue(value, 'raw-disclosures')
  const channel = objectValue(item.channelDetails, 'channelDetails')
  return {
    channelDetails: {
      displayName: nullableText(channel.displayName, 'channelDetails.displayName'),
      paths: decodeChannelPaths(channel.paths),
      pushApiStatus:
        channel.pushApiStatus === null ? null : decodeEmbeddedPush(channel.pushApiStatus),
    },
    configurations: typedMap(item.configurations, 'configurations', decodeConfiguration),
    placements: typedMap(item.placements, 'placements', decodePlacement),
    textTemplates: typedMap(item.textTemplates, 'textTemplates', decodeTextTemplate),
    pages: typedList(item.pages, 'pages', decodePage),
  }
}

function decodeContentOverviewItem(value: unknown): ContentOverviewItem {
  const item = objectValue(value, 'overview content')
  return {
    id: textValue(item.id, 'overview.id'),
    pageUrl: textValue(item.pageUrl, 'overview.pageUrl'),
    contentType: textValue(item.contentType, 'overview.contentType'),
    contentHtmlTag: textValue(item.contentHtmlTag, 'overview.contentHtmlTag'),
    contentDisplay: item.contentDisplay,
    disclosureType: nullableText(item.disclosureType, 'overview.disclosureType'),
    configurationRef: nullableText(item.configurationRef, 'overview.configurationRef'),
    configurationName: nullableText(item.configurationName, 'overview.configurationName'),
    isDisclosed:
      item.isDisclosed === null ? null : booleanValue(item.isDisclosed, 'overview.isDisclosed'),
    issues: typedList(item.issues, 'overview.issues', decodeIssue),
  }
}

function decodePageEnvelope<T>(
  input: unknown,
  itemField: string,
  parse: (value: unknown) => T,
): {
  content: T[]
  totalPages: number
  totalElements: number
  pageNumber: number
  pageSize: number
  first: boolean
  last: boolean
  numberOfElements: number
  empty: boolean
} {
  const item = objectValue(input, 'pagination')
  return {
    content: typedList(item.content, itemField, parse),
    totalPages: numberValue(item.totalPages, 'totalPages'),
    totalElements: numberValue(item.totalElements, 'totalElements'),
    pageNumber: numberValue(item.pageNumber, 'pageNumber'),
    pageSize: numberValue(item.pageSize, 'pageSize'),
    first: booleanValue(item.first, 'first'),
    last: booleanValue(item.last, 'last'),
    numberOfElements: numberValue(item.numberOfElements, 'numberOfElements'),
    empty: booleanValue(item.empty, 'empty'),
  }
}

function decodeContentOverview(value: unknown): ContentOverviewPage {
  return decodePageEnvelope(value, 'content', decodeContentOverviewItem)
}

function decodePageUrls(value: unknown): { pageUrls: ContentOverviewPageUrlOption[] } {
  const item = objectValue(value, 'pageUrls')
  return {
    pageUrls: typedList(item.pageUrls, 'pageUrls', (entry) => {
      const url = objectValue(entry, 'pageUrl')
      return {
        pageUrl: textValue(url.pageUrl, 'pageUrl'),
        contentCount: numberValue(url.contentCount, 'contentCount'),
      }
    }),
  }
}

function decodeRenderStatus(value: unknown): RenderScriptSyncStatusResponse {
  const item = objectValue(value, 'renderScriptSyncStatus')
  return {
    ok: booleanValue(item.ok, 'renderScriptSyncStatus.ok'),
    message: textValue(item.message, 'renderScriptSyncStatus.message'),
    statuses: typedList(item.statuses, 'renderer statuses', (entry) => {
      const status = objectValue(entry, 'renderer status')
      return {
        fileName: textValue(status.fileName, 'fileName'),
        requiredVersion: textValue(status.requiredVersion, 'requiredVersion'),
        cachedVersion: nullableText(status.cachedVersion, 'cachedVersion'),
        lastFetchOk: booleanValue(status.lastFetchOk, 'lastFetchOk'),
        lastFetchErrorMessage: nullableText(status.lastFetchErrorMessage, 'lastFetchErrorMessage'),
        lastFetchAt: nullableText(status.lastFetchAt, 'lastFetchAt'),
      }
    }),
  }
}

function decodePushStatus(value: unknown): PushApiStatus {
  const item = objectValue(value, 'push-api')
  const state = item.lastPushAttemptStatus
  if (state !== 'SUCCESS' && state !== 'FAILURE' && state !== null)
    return badResponse('push-api.lastPushAttemptStatus')
  return {
    configured: booleanValue(item.configured, 'configured'),
    enabled: booleanValue(item.enabled, 'enabled'),
    endpointUrl: nullableText(item.endpointUrl, 'endpointUrl'),
    hasCredential: booleanValue(item.hasCredential, 'hasCredential'),
    secretStub: nullableText(item.secretStub, 'secretStub'),
    lastPushAttemptAt: nullableText(item.lastPushAttemptAt, 'lastPushAttemptAt'),
    lastPushAttemptStatus: state,
    lastPushAttemptStatusMessage: nullableText(
      item.lastPushAttemptStatusMessage,
      'lastPushAttemptStatusMessage',
    ),
    lastSuccessfulPushAt: nullableText(item.lastSuccessfulPushAt, 'lastSuccessfulPushAt'),
    lastSuccessfulPushMessage: nullableText(
      item.lastSuccessfulPushMessage,
      'lastSuccessfulPushMessage',
    ),
    receivingUrl: textValue(item.receivingUrl, 'receivingUrl'),
  }
}

function decodeReset(value: unknown): UnregisterFromChannelResult {
  const item = objectValue(value, 'unregister-from-channel')
  return {
    ok: booleanValue(item.ok, 'unregister.ok'),
    backendRemovalWarning: nullableText(
      item.backendRemovalWarning,
      'unregister.backendRemovalWarning',
    ),
  }
}

function decodePushLogEntry(value: unknown): PushReceivedLogEntry {
  const item = objectValue(value, 'push receipt')
  return {
    id: numberValue(item.id, 'receipt.id'),
    receivedAt: textValue(item.receivedAt, 'receipt.receivedAt'),
    instruction: textValue(item.instruction, 'receipt.instruction'),
    ref: nullableText(item.ref, 'receipt.ref'),
    appliedSuccessfully: booleanValue(item.appliedSuccessfully, 'receipt.appliedSuccessfully'),
    errorMessage: nullableText(item.errorMessage, 'receipt.errorMessage'),
  }
}

function decodePushLog(value: unknown): PushReceivedLogPage {
  return decodePageEnvelope(value, 'push receipt', decodePushLogEntry)
}
